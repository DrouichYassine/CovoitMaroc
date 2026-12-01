<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\City;
use App\Entity\Trip;
use App\Entity\TripStop;
use App\Entity\User;
use App\Exception\CovoiturageDomainException;
use App\Form\TripSearchType;
use App\Repository\TripRepository;
use App\Service\BookingService;
use App\Service\SeatAvailabilityService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

final class TripSearchController extends AbstractController
{
    #[Route('/search', name: 'app_search', methods: ['GET'])]
    public function search(
        Request $request,
        TripRepository $tripRepository,
        SeatAvailabilityService $seatAvailabilityService,
    ): Response {
        $form = $this->createForm(TripSearchType::class);
        $form->handleRequest($request);

        $data = $form->isSubmitted() ? $form->getData() : [];
        /** @var City|null $fromCity */
        $fromCity = $data['from'] ?? null;
        /** @var City|null $toCity */
        $toCity = $data['to'] ?? null;
        /** @var \DateTimeInterface|null $date */
        $date = $data['date'] ?? null;
        $minSeats = max(1, (int) ($data['seats'] ?? 1));

        $candidates = $tripRepository->searchCandidateTrips($fromCity, $toCity, $date);
        $results = [];

        foreach ($candidates as $trip) {
            $originStop = $fromCity !== null ? $trip->getStopByCity($fromCity) : $trip->getOriginStop();
            $arrivalStop = $toCity !== null ? $trip->getStopByCity($toCity) : $trip->getDestinationStop();

            if ($originStop === null || $arrivalStop === null) {
                continue;
            }
            if ($originStop->getStopOrder() >= $arrivalStop->getStopOrder()) {
                continue;
            }

            $availableSeats = $seatAvailabilityService->getAvailableSeats($trip, $originStop, $arrivalStop);
            if ($availableSeats < $minSeats) {
                continue;
            }

            $results[] = [
                'trip' => $trip,
                'fromStop' => $originStop,
                'toStop' => $arrivalStop,
                'availableSeats' => $availableSeats,
                'segmentPriceMad' => max(0, $arrivalStop->getCumulativePriceMad() - $originStop->getCumulativePriceMad()),
                'segmentDistanceKm' => round(
                    max(0.0, $arrivalStop->getDistanceFromOriginKm() - $originStop->getDistanceFromOriginKm()),
                    1
                ),
                'segmentDurationMinutes' => max(
                    0,
                    $arrivalStop->getDurationFromOriginMinutes() - $originStop->getDurationFromOriginMinutes()
                ),
            ];
        }

        return $this->render('search/index.html.twig', [
            'searchForm' => $form->createView(),
            'results' => $results,
            'fromCity' => $fromCity,
            'toCity' => $toCity,
            'requestedSeats' => $minSeats,
        ]);
    }

    #[Route('/trips/{id}', name: 'app_trip_show', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function show(
        Trip $trip,
        Request $request,
        SeatAvailabilityService $seatAvailabilityService,
    ): Response {
        $stops = $trip->getStops()->getValues();
        if (count($stops) < 2) {
            throw $this->createNotFoundException('Trajet incomplet.');
        }

        $selectedFromId = $request->query->getInt('fromStop', $stops[0]->getId() ?? 0);
        $selectedToId = $request->query->getInt('toStop', $stops[count($stops) - 1]->getId() ?? 0);

        $selectedFrom = $stops[0];
        $selectedTo = $stops[count($stops) - 1];
        foreach ($stops as $stop) {
            if ($stop->getId() === $selectedFromId) {
                $selectedFrom = $stop;
            }
            if ($stop->getId() === $selectedToId) {
                $selectedTo = $stop;
            }
        }
        if ($selectedFrom->getStopOrder() >= $selectedTo->getStopOrder()) {
            $selectedFrom = $stops[0];
            $selectedTo = $stops[count($stops) - 1];
        }

        $segmentPrices = [];
        $segmentAvailabilities = [];
        foreach ($stops as $i => $fromStop) {
            foreach ($stops as $j => $toStop) {
                if ($i < $j) {
                    $key = $fromStop->getId() . '_' . $toStop->getId();
                    $segmentPrices[$key] = max(0, $toStop->getCumulativePriceMad() - $fromStop->getCumulativePriceMad());
                    $segmentAvailabilities[$key] = $seatAvailabilityService->getAvailableSeats($trip, $fromStop, $toStop);
                }
            }
        }

        $mapStops = array_map(
            static fn (TripStop $s): array => [
                'name' => $s->getCity()?->getName() ?? '',
                'meetingPoint' => $s->getMeetingPoint(),
                'time' => $s->getDepartureAt()->format('d/m H:i'),
                'lat' => $s->getCity()?->getLatitude() ?? 0.0,
                'lon' => $s->getCity()?->getLongitude() ?? 0.0,
                'order' => $s->getStopOrder(),
            ],
            $stops
        );

        return $this->render('trip/show.html.twig', [
            'trip' => $trip,
            'stops' => $stops,
            'selectedFrom' => $selectedFrom,
            'selectedTo' => $selectedTo,
            'availableSeats' => $seatAvailabilityService->getAvailableSeats($trip, $selectedFrom, $selectedTo),
            'breakdown' => $seatAvailabilityService->getSegmentBreakdown($trip),
            'segmentPrices' => $segmentPrices,
            'segmentAvailabilities' => $segmentAvailabilities,
            'mapStops' => $mapStops,
        ]);
    }

    #[Route('/trips/{id}/book', name: 'app_trip_book', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsGranted('ROLE_PASSENGER')]
    public function book(
        Trip $trip,
        Request $request,
        BookingService $bookingService,
    ): Response {
        if (!$this->isCsrfTokenValid('book_trip_' . $trip->getId(), (string) $request->request->get('_token'))) {
            $this->addFlash('danger', 'Jeton de sécurité invalide.');

            return $this->redirectToRoute('app_trip_show', ['id' => $trip->getId()]);
        }

        $fromStopId = $request->request->getInt('departure_stop_id');
        $toStopId = $request->request->getInt('arrival_stop_id');
        $seats = max(1, $request->request->getInt('seats', 1));

        /** @var User $user */
        $user = $this->getUser();

        try {
            $booking = $bookingService->book($user, (int) $trip->getId(), $fromStopId, $toStopId, $seats);
            $this->addFlash(
                'success',
                sprintf(
                    'Réservation %s confirmée (%d place(s) — %d MAD payés en mode simulé) !',
                    $booking->getReference(),
                    $booking->getSeatsBooked(),
                    $booking->getTotalPriceMad()
                )
            );

            return $this->redirectToRoute('app_bookings');
        } catch (CovoiturageDomainException|\InvalidArgumentException $e) {
            $this->addFlash('danger', $e->getMessage());

            return $this->redirectToRoute('app_trip_show', [
                'id' => $trip->getId(),
                'fromStop' => $fromStopId,
                'toStop' => $toStopId,
            ]);
        }
    }
}
