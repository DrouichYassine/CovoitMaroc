<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\City;
use App\Entity\Trip;
use App\Entity\TripRequest;
use App\Entity\TripStop;
use App\Entity\User;
use App\Entity\Vehicle;
use App\Enum\TripStatus;
use App\Exception\CovoiturageDomainException;
use App\Form\VehicleType;
use App\Repository\CityRepository;
use App\Repository\TripRepository;
use App\Repository\TripRequestRepository;
use App\Repository\VehicleRepository;
use App\Service\CancellationService;
use App\Service\Routing\OsrmClient;
use App\Service\SeatAvailabilityService;
use App\Service\TripManagementService;
use App\Service\TripRequestService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_DRIVER')]
#[Route('/driver')]
final class DriverController extends AbstractController
{
    #[Route('/vehicles', name: 'app_driver_vehicles', methods: ['GET', 'POST'])]
    public function vehicles(
        Request $request,
        VehicleRepository $vehicleRepository,
        EntityManagerInterface $entityManager,
    ): Response {
        /** @var User $user */
        $user = $this->getUser();

        $vehicle = new Vehicle();
        $form = $this->createForm(VehicleType::class, $vehicle);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $vehicle->setOwner($user);
            $entityManager->persist($vehicle);
            $entityManager->flush();

            $this->addFlash('success', 'Véhicule ajouté à votre profil.');

            return $this->redirectToRoute('app_driver_vehicles');
        }

        return $this->render('driver/vehicles.html.twig', [
            'vehicles' => $vehicleRepository->findByOwner($user),
            'vehicleForm' => $form->createView(),
        ]);
    }

    #[Route('/vehicles/{id}/delete', name: 'app_driver_vehicle_delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function deleteVehicle(
        Vehicle $vehicle,
        Request $request,
        EntityManagerInterface $entityManager,
    ): Response {
        /** @var User $user */
        $user = $this->getUser();
        if ($vehicle->getOwner()?->getId() !== $user->getId()) {
            throw $this->createAccessDeniedException();
        }

        if (!$this->isCsrfTokenValid('delete_vehicle_' . $vehicle->getId(), (string) $request->request->get('_token'))) {
            $this->addFlash('danger', 'Jeton de sécurité invalide.');

            return $this->redirectToRoute('app_driver_vehicles');
        }

        $linkedTrip = $entityManager->getRepository(Trip::class)->findOneBy(['vehicle' => $vehicle]);
        if ($linkedTrip !== null) {
            $this->addFlash('warning', 'Ce véhicule est lié à un trajet existant et ne peut pas être supprimé.');

            return $this->redirectToRoute('app_driver_vehicles');
        }

        $entityManager->remove($vehicle);
        $entityManager->flush();
        $this->addFlash('info', 'Véhicule supprimé.');

        return $this->redirectToRoute('app_driver_vehicles');
    }

    #[Route('/trips', name: 'app_driver_trips', methods: ['GET'])]
    public function trips(
        TripRepository $tripRepository,
        SeatAvailabilityService $seatAvailabilityService,
    ): Response {
        /** @var User $user */
        $user = $this->getUser();
        $trips = $tripRepository->findByDriver($user);

        $items = [];
        foreach ($trips as $trip) {
            $items[] = [
                'trip' => $trip,
                'breakdown' => $seatAvailabilityService->getSegmentBreakdown($trip),
            ];
        }

        return $this->render('driver/trips.html.twig', [
            'items' => $items,
        ]);
    }

    #[Route('/requests', name: 'app_driver_requests', methods: ['GET'])]
    public function requests(
        TripRequestRepository $tripRequestRepository,
        VehicleRepository $vehicleRepository,
    ): Response {
        /** @var User $user */
        $user = $this->getUser();

        return $this->render('driver/requests.html.twig', [
            'requests' => $tripRequestRepository->findOpenRequests(),
            'vehicles' => $vehicleRepository->findByOwner($user),
        ]);
    }

    #[Route('/requests/{id}/accept', name: 'app_driver_request_accept', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function acceptRequest(
        TripRequest $tripRequest,
        Request $request,
        VehicleRepository $vehicleRepository,
        TripRequestService $tripRequestService,
    ): Response {
        if (!$this->isCsrfTokenValid('accept_request_' . $tripRequest->getId(), (string) $request->request->get('_token'))) {
            $this->addFlash('danger', 'Jeton de sécurité invalide.');

            return $this->redirectToRoute('app_driver_requests');
        }

        /** @var User $driver */
        $driver = $this->getUser();
        $vehicle = $vehicleRepository->find($request->request->getInt('vehicle_id'));

        if (!$vehicle instanceof Vehicle) {
            $this->addFlash('warning', 'Veuillez sélectionner un véhicule valide (ou en ajouter un dans Mes véhicules).');

            return $this->redirectToRoute('app_driver_requests');
        }

        $priceRaw = $request->request->get('price_per_seat_mad');
        $pricePerSeat = ($priceRaw !== null && $priceRaw !== '') ? (int) $priceRaw : null;
        $notes = (string) $request->request->get('notes', '');

        try {
            $trip = $tripRequestService->acceptRequest(
                (int) $tripRequest->getId(),
                $driver,
                $vehicle,
                $pricePerSeat,
                $notes
            );

            $this->addFlash(
                'success',
                sprintf(
                    'Demande prise en charge ! Le trajet %s est publié et le passager est confirmé.',
                    $trip->getRouteSummary()
                )
            );

            return $this->redirectToRoute('app_driver_trips');
        } catch (CovoiturageDomainException|\InvalidArgumentException $e) {
            $this->addFlash('danger', $e->getMessage());

            return $this->redirectToRoute('app_driver_requests');
        }
    }

    #[Route('/trips/new', name: 'app_driver_trip_new', methods: ['GET', 'POST'])]
    public function newTrip(
        Request $request,
        VehicleRepository $vehicleRepository,
        CityRepository $cityRepository,
        OsrmClient $osrmClient,
        EntityManagerInterface $entityManager,
    ): Response {
        /** @var User $user */
        $user = $this->getUser();
        $vehicles = $vehicleRepository->findByOwner($user);
        $cities = $cityRepository->findAllOrdered();

        if ($vehicles === []) {
            $this->addFlash('warning', 'Ajoutez d\'abord un véhicule avant de publier un trajet.');

            return $this->redirectToRoute('app_driver_vehicles');
        }

        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('create_trip', (string) $request->request->get('_token'))) {
                $this->addFlash('danger', 'Jeton de sécurité invalide.');

                return $this->redirectToRoute('app_driver_trip_new');
            }

            try {
                $vehicle = $vehicleRepository->find($request->request->getInt('vehicle_id'));
                if (!$vehicle instanceof Vehicle || $vehicle->getOwner()?->getId() !== $user->getId()) {
                    throw new \InvalidArgumentException('Véhicule invalide.');
                }

                $totalSeats = $request->request->getInt('total_seats');
                if ($totalSeats < 1 || $totalSeats > $vehicle->getTotalSeats()) {
                    throw new \InvalidArgumentException(sprintf(
                        'Le nombre de places doit être compris entre 1 et %d (capacité du véhicule).',
                        $vehicle->getTotalSeats()
                    ));
                }

                /** @var array<int, array<string, mixed>> $rawStops */
                $rawStops = $request->request->all('stops');
                $parsedStops = $this->parseAndValidateStops($rawStops, $cityRepository);

                $waypoints = array_map(
                    static fn (array $s): array => [
                        'name' => $s['city']->getName(),
                        'latitude' => $s['city']->getLatitude(),
                        'longitude' => $s['city']->getLongitude(),
                    ],
                    $parsedStops
                );

                $routeEstimate = $osrmClient->estimateRoute($waypoints);
                $hasSingleTotalPrice = $request->request->has('total_price_mad') && $request->request->get('total_price_mad') !== '';
                $singleTotalPriceMad = $hasSingleTotalPrice ? $request->request->getInt('total_price_mad') : null;
                if ($singleTotalPriceMad !== null && $singleTotalPriceMad < 1) {
                    throw new \InvalidArgumentException('Le tarif total du trajet doit être supérieur à 0 MAD.');
                }

                $trip = (new Trip())
                    ->setDriver($user)
                    ->setVehicle($vehicle)
                    ->setStatus(TripStatus::PUBLISHED)
                    ->setTotalSeats($totalSeats)
                    ->setTotalDistanceKm((float) $routeEstimate['totalDistanceKm'])
                    ->setTotalDurationMinutes((int) $routeEstimate['totalDurationMinutes'])
                    ->setSuggestedTotalPriceMad((int) $routeEstimate['suggestedTotalPriceMad'])
                    ->setRouteGeometry($routeEstimate['geometry'])
                    ->setNotes(trim((string) $request->request->get('notes', '')) ?: null);

                $stopsCount = count($parsedStops);
                $totalDistanceKm = max(1.0, (float) $routeEstimate['totalDistanceKm']);
                $prevCumulativePrice = 0;

                foreach ($parsedStops as $idx => $stopData) {
                    $estStop = $routeEstimate['stops'][$idx] ?? [
                        'distanceFromOriginKm' => 0.0,
                        'durationFromOriginMinutes' => 0,
                    ];

                    if ($singleTotalPriceMad !== null) {
                        if ($idx === 0) {
                            $cumulativePrice = 0;
                        } elseif ($idx === $stopsCount - 1) {
                            $cumulativePrice = $singleTotalPriceMad;
                        } else {
                            $ratio = ((float) $estStop['distanceFromOriginKm']) / $totalDistanceKm;
                            $prorated = (int) (round(($singleTotalPriceMad * $ratio) / 5) * 5);
                            $cumulativePrice = max($prevCumulativePrice, min($singleTotalPriceMad, $prorated));
                        }
                        $prevCumulativePrice = $cumulativePrice;
                    } else {
                        $cumulativePrice = $stopData['cumulativePriceMad'];
                    }

                    $stop = (new TripStop())
                        ->setCity($stopData['city'])
                        ->setStopOrder($idx)
                        ->setMeetingPoint($stopData['meetingPoint'])
                        ->setDepartureAt($stopData['departureAt'])
                        ->setDistanceFromOriginKm((float) $estStop['distanceFromOriginKm'])
                        ->setDurationFromOriginMinutes((int) $estStop['durationFromOriginMinutes'])
                        ->setCumulativePriceMad($cumulativePrice);

                    $trip->addStop($stop);
                }

                $entityManager->persist($trip);
                $entityManager->flush();

                $this->addFlash('success', sprintf('Trajet %s publié avec succès !', $trip->getRouteSummary()));

                return $this->redirectToRoute('app_driver_trips');
            } catch (\Throwable $e) {
                $this->addFlash('danger', $e->getMessage());
            }
        }

        return $this->render('driver/trip_new.html.twig', [
            'vehicles' => $vehicles,
            'cities' => $cities,
            'defaultDeparture' => (new \DateTimeImmutable('+1 day'))->setTime(8, 0)->format('Y-m-d\TH:i'),
        ]);
    }

    #[Route('/trips/{id}/edit', name: 'app_driver_trip_edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function editTrip(
        Trip $trip,
        Request $request,
        CityRepository $cityRepository,
        TripManagementService $tripManagementService,
        EntityManagerInterface $entityManager,
    ): Response {
        /** @var User $user */
        $user = $this->getUser();
        if ($trip->getDriver()?->getId() !== $user->getId()) {
            throw $this->createAccessDeniedException();
        }

        $hasActiveBookings = $tripManagementService->hasActiveBookings($trip);

        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('edit_trip_' . $trip->getId(), (string) $request->request->get('_token'))) {
                $this->addFlash('danger', 'Jeton de sécurité invalide.');

                return $this->redirectToRoute('app_driver_trip_edit', ['id' => $trip->getId()]);
            }

            try {
                /** @var array<int, array<string, mixed>> $rawStops */
                $rawStops = $request->request->all('stops');
                $parsedStops = $this->parseAndValidateStops($rawStops, $cityRepository);

                $submittedForCheck = array_map(
                    static fn (array $s): array => [
                        'cityId' => (int) $s['city']->getId(),
                        'meetingPoint' => $s['meetingPoint'],
                        'departureAt' => $s['departureAt'],
                        'cumulativePriceMad' => $s['cumulativePriceMad'],
                    ],
                    $parsedStops
                );

                $tripManagementService->assertCanModifyStops($trip, $submittedForCheck);

                $existingStops = $trip->getStops()->getValues();
                foreach ($parsedStops as $idx => $stopData) {
                    if (isset($existingStops[$idx])) {
                        $existingStops[$idx]
                            ->setMeetingPoint($stopData['meetingPoint'])
                            ->setDepartureAt($stopData['departureAt'])
                            ->setCumulativePriceMad($stopData['cumulativePriceMad']);
                    }
                }

                $trip->setNotes(trim((string) $request->request->get('notes', '')) ?: null);
                $entityManager->flush();

                $this->addFlash('success', 'Trajet mis à jour.');

                return $this->redirectToRoute('app_driver_trips');
            } catch (CovoiturageDomainException|\InvalidArgumentException $e) {
                $this->addFlash('danger', $e->getMessage());
            }
        }

        return $this->render('driver/trip_edit.html.twig', [
            'trip' => $trip,
            'hasActiveBookings' => $hasActiveBookings,
            'maxShiftMinutes' => TripManagementService::MAX_SCHEDULE_SHIFT_MINUTES_WHEN_BOOKED,
        ]);
    }

    #[Route('/trips/{id}/start', name: 'app_driver_trip_start', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function startTrip(
        Trip $trip,
        Request $request,
        TripManagementService $tripManagementService,
    ): Response {
        if (!$this->isCsrfTokenValid('trip_action_' . $trip->getId(), (string) $request->request->get('_token'))) {
            $this->addFlash('danger', 'Jeton de sécurité invalide.');

            return $this->redirectToRoute('app_driver_trips');
        }

        /** @var User $user */
        $user = $this->getUser();

        try {
            $tripManagementService->startTrip($trip, $user);
            $this->addFlash('info', 'Trajet démarré.');
        } catch (CovoiturageDomainException $e) {
            $this->addFlash('danger', $e->getMessage());
        }

        return $this->redirectToRoute('app_driver_trips');
    }

    #[Route('/trips/{id}/complete', name: 'app_driver_trip_complete', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function completeTrip(
        Trip $trip,
        Request $request,
        TripManagementService $tripManagementService,
    ): Response {
        if (!$this->isCsrfTokenValid('trip_action_' . $trip->getId(), (string) $request->request->get('_token'))) {
            $this->addFlash('danger', 'Jeton de sécurité invalide.');

            return $this->redirectToRoute('app_driver_trips');
        }

        /** @var User $user */
        $user = $this->getUser();

        try {
            $tripManagementService->completeTrip($trip, $user);
            $this->addFlash('success', 'Trajet marqué comme terminé ! Les avis sont désormais ouverts.');
        } catch (CovoiturageDomainException $e) {
            $this->addFlash('danger', $e->getMessage());
        }

        return $this->redirectToRoute('app_driver_trips');
    }

    #[Route('/trips/{id}/cancel', name: 'app_driver_trip_cancel', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function cancelTrip(
        Trip $trip,
        Request $request,
        CancellationService $cancellationService,
    ): Response {
        if (!$this->isCsrfTokenValid('trip_action_' . $trip->getId(), (string) $request->request->get('_token'))) {
            $this->addFlash('danger', 'Jeton de sécurité invalide.');

            return $this->redirectToRoute('app_driver_trips');
        }

        /** @var User $user */
        $user = $this->getUser();
        $reason = (string) $request->request->get('reason', '');

        try {
            $cancellationService->cancelTripByDriver((int) $trip->getId(), $user, $reason);
            $this->addFlash('warning', 'Trajet annulé. Tous les passagers concernés ont été remboursés à 100 %.');
        } catch (CovoiturageDomainException|\InvalidArgumentException $e) {
            $this->addFlash('danger', $e->getMessage());
        }

        return $this->redirectToRoute('app_driver_trips');
    }

    /**
     * @param array<int|string, array<string, mixed>> $rawStops
     * @return list<array{city: City, meetingPoint: string, departureAt: \DateTimeImmutable, cumulativePriceMad: int}>
     */
    private function parseAndValidateStops(array $rawStops, CityRepository $cityRepository): array
    {
        $rawStops = array_values($rawStops);
        if (count($rawStops) < 2) {
            throw new \InvalidArgumentException('Un trajet doit comporter au moins une ville de départ et une ville d\'arrivée.');
        }

        $parsed = [];
        $seenCityIds = [];
        $prevTime = null;
        $prevPrice = -1;

        foreach ($rawStops as $index => $row) {
            $cityId = (int) ($row['city_id'] ?? 0);
            $city = $cityRepository->find($cityId);
            if (!$city instanceof City) {
                throw new \InvalidArgumentException(sprintf('Ville invalide pour l\'étape #%d.', $index + 1));
            }

            if (in_array($city->getId(), $seenCityIds, true)) {
                throw new \InvalidArgumentException(sprintf('La ville %s apparaît plusieurs fois dans le trajet.', $city->getName()));
            }
            $seenCityIds[] = $city->getId();

            $meetingPoint = trim((string) ($row['meeting_point'] ?? ''));
            if ($meetingPoint === '') {
                throw new \InvalidArgumentException(sprintf('Précisez un point de rendez-vous pour %s.', $city->getName()));
            }

            $timeRaw = (string) ($row['departure_at'] ?? '');
            try {
                $departureAt = new \DateTimeImmutable($timeRaw);
            } catch (\Throwable) {
                throw new \InvalidArgumentException(sprintf('Date/heure invalide pour %s.', $city->getName()));
            }

            if ($prevTime !== null && $departureAt <= $prevTime) {
                throw new \InvalidArgumentException(sprintf(
                    'L\'horaire à %s doit être postérieur à l\'étape précédente.',
                    $city->getName()
                ));
            }
            $prevTime = $departureAt;

            $cumulativePrice = $index === 0 ? 0 : max(0, (int) ($row['cumulative_price_mad'] ?? 0));
            if ($cumulativePrice < $prevPrice) {
                throw new \InvalidArgumentException(sprintf(
                    'Le tarif cumulé jusqu\'à %s (%d MAD) ne peut pas être inférieur à l\'étape précédente.',
                    $city->getName(),
                    $cumulativePrice
                ));
            }
            $prevPrice = $cumulativePrice;

            $parsed[] = [
                'city' => $city,
                'meetingPoint' => $meetingPoint,
                'departureAt' => $departureAt,
                'cumulativePriceMad' => $cumulativePrice,
            ];
        }

        return $parsed;
    }
}
