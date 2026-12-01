<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use App\Form\TripSearchType;
use App\Repository\CityRepository;
use App\Repository\TripRepository;
use App\Repository\TripRequestRepository;
use App\Repository\VehicleRepository;
use App\Service\SeatAvailabilityService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class HomeController extends AbstractController
{
    #[Route('/', name: 'app_home', methods: ['GET'])]
    public function index(
        CityRepository $cityRepository,
        TripRepository $tripRepository,
        TripRequestRepository $tripRequestRepository,
        VehicleRepository $vehicleRepository,
        SeatAvailabilityService $seatAvailabilityService,
    ): Response {
        if ($this->isGranted('ROLE_ADMIN')) {
            return $this->redirectToRoute('app_admin_dashboard');
        }

        if ($this->isGranted('ROLE_DRIVER') && !$this->isGranted('ROLE_PASSENGER')) {
            /** @var User $driver */
            $driver = $this->getUser();

            return $this->render('home/driver.html.twig', [
                'openRequests' => $tripRequestRepository->findOpenRequests(),
                'myTrips' => $tripRepository->findByDriver($driver),
                'vehicles' => $vehicleRepository->findByOwner($driver),
            ]);
        }

        $searchForm = $this->createForm(TripSearchType::class, null, [
            'action' => $this->generateUrl('app_search'),
        ]);

        $highlights = [];
        foreach ($tripRepository->findUpcomingHighlights(6) as $trip) {
            $origin = $trip->getOriginStop();
            $dest = $trip->getDestinationStop();
            if ($origin === null || $dest === null || $origin->getStopOrder() >= $dest->getStopOrder()) {
                continue;
            }
            $availableSeats = $seatAvailabilityService->getAvailableSeats($trip, $origin, $dest);
            $highlights[] = [
                'trip' => $trip,
                'origin' => $origin,
                'destination' => $dest,
                'availableSeats' => $availableSeats,
                'priceMad' => $dest->getCumulativePriceMad() - $origin->getCumulativePriceMad(),
            ];
        }

        return $this->render('home/index.html.twig', [
            'searchForm' => $searchForm->createView(),
            'popularCities' => $cityRepository->findPopular(),
            'highlights' => $highlights,
        ]);
    }
}
