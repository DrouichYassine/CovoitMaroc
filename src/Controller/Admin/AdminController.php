<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\City;
use App\Entity\Review;
use App\Entity\Trip;
use App\Entity\User;
use App\Enum\BookingStatus;
use App\Enum\TripStatus;
use App\Exception\CovoiturageDomainException;
use App\Repository\BookingRepository;
use App\Repository\CityRepository;
use App\Repository\ReviewRepository;
use App\Repository\TripRepository;
use App\Repository\UserRepository;
use App\Repository\VehicleRepository;
use App\Service\AdminUserManagementService;
use App\Service\CancellationService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_ADMIN')]
#[Route('/admin')]
final class AdminController extends AbstractController
{
    #[Route('', name: 'app_admin_dashboard', methods: ['GET'])]
    public function dashboard(
        UserRepository $userRepository,
        VehicleRepository $vehicleRepository,
        CityRepository $cityRepository,
        TripRepository $tripRepository,
        BookingRepository $bookingRepository,
        ReviewRepository $reviewRepository,
    ): Response {
        $allTrips = $tripRepository->findAll();
        $allBookings = $bookingRepository->findAll();

        $publishedTrips = 0;
        $completedTrips = 0;
        $cancelledTrips = 0;
        foreach ($allTrips as $t) {
            match ($t->getStatus()) {
                TripStatus::PUBLISHED, TripStatus::IN_PROGRESS => ++$publishedTrips,
                TripStatus::COMPLETED => ++$completedTrips,
                TripStatus::CANCELLED => ++$cancelledTrips,
            };
        }

        $confirmedRevenue = 0;
        $activeBookingsCount = 0;
        foreach ($allBookings as $b) {
            if ($b->getStatus()->isActiveSeatsHolding()) {
                ++$activeBookingsCount;
                $confirmedRevenue += $b->getTotalPriceMad();
            }
        }

        $allUsers = $userRepository->findAll();
        $driversCount = 0;
        $passengersCount = 0;
        foreach ($allUsers as $u) {
            $roles = $u->getRoles();
            if (in_array('ROLE_ADMIN', $roles, true)) {
                continue;
            }
            if (in_array('ROLE_DRIVER', $roles, true)) {
                ++$driversCount;
            } else {
                ++$passengersCount;
            }
        }

        return $this->render('admin/dashboard.html.twig', [
            'usersCount' => $driversCount + $passengersCount,
            'driversCount' => $driversCount,
            'passengersCount' => $passengersCount,
            'vehiclesCount' => $vehicleRepository->count([]),
            'citiesCount' => $cityRepository->count([]),
            'tripsCount' => count($allTrips),
            'publishedTripsCount' => $publishedTrips,
            'completedTripsCount' => $completedTrips,
            'cancelledTripsCount' => $cancelledTrips,
            'activeBookingsCount' => $activeBookingsCount,
            'confirmedRevenueMad' => $confirmedRevenue,
            'reviewsCount' => $reviewRepository->count([]),
            'recentTrips' => $tripRepository->findBy([], ['createdAt' => 'DESC'], 6),
        ]);
    }

    #[Route('/cities', name: 'app_admin_cities', methods: ['GET', 'POST'])]
    public function cities(
        Request $request,
        CityRepository $cityRepository,
        EntityManagerInterface $entityManager,
    ): Response {
        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('admin_add_city', (string) $request->request->get('_token'))) {
                $this->addFlash('danger', 'Jeton invalide.');

                return $this->redirectToRoute('app_admin_cities');
            }

            $name = trim((string) $request->request->get('name'));
            $region = trim((string) $request->request->get('region'));
            $lat = (float) $request->request->get('latitude');
            $lon = (float) $request->request->get('longitude');
            $popular = (bool) $request->request->get('is_popular', false);

            if ($name === '' || $region === '') {
                $this->addFlash('danger', 'Le nom et la région sont obligatoires.');
            } else {
                $slug = trim((string) preg_replace('/[^a-z0-9]+/', '-', mb_strtolower(iconv('UTF-8', 'ASCII//TRANSLIT', $name) ?: $name)), '-');
                if ($cityRepository->findOneBySlug($slug) !== null) {
                    $this->addFlash('warning', 'Cette ville existe déjà.');
                } else {
                    $city = (new City())
                        ->setName($name)
                        ->setSlug($slug)
                        ->setRegion($region)
                        ->setLatitude($lat)
                        ->setLongitude($lon)
                        ->setIsPopular($popular);
                    $entityManager->persist($city);
                    $entityManager->flush();
                    $this->addFlash('success', sprintf('Ville "%s" ajoutée.', $name));
                }
            }

            return $this->redirectToRoute('app_admin_cities');
        }

        return $this->render('admin/cities.html.twig', [
            'cities' => $cityRepository->findAllOrdered(),
        ]);
    }

    #[Route('/cities/{id}/toggle-popular', name: 'app_admin_city_toggle_popular', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function toggleCityPopular(City $city, Request $request, EntityManagerInterface $entityManager): Response
    {
        if ($this->isCsrfTokenValid('admin_city_' . $city->getId(), (string) $request->request->get('_token'))) {
            $city->setIsPopular(!$city->isPopular());
            $entityManager->flush();
        }

        return $this->redirectToRoute('app_admin_cities');
    }

    #[Route('/trips', name: 'app_admin_trips', methods: ['GET'])]
    public function trips(TripRepository $tripRepository): Response
    {
        return $this->render('admin/trips.html.twig', [
            'trips' => $tripRepository->findBy([], ['createdAt' => 'DESC']),
        ]);
    }

    #[Route('/trips/{id}/cancel', name: 'app_admin_trip_cancel', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function cancelTrip(Trip $trip, Request $request, CancellationService $cancellationService): Response
    {
        if ($this->isCsrfTokenValid('admin_cancel_trip_' . $trip->getId(), (string) $request->request->get('_token'))) {
            /** @var User $admin */
            $admin = $this->getUser();
            try {
                $cancellationService->cancelTripByDriver((int) $trip->getId(), $admin, 'Annulation administrative');
                $this->addFlash('warning', 'Trajet annulé par l\'administration (remboursement 100 %).');
            } catch (\Throwable $e) {
                $this->addFlash('danger', $e->getMessage());
            }
        }

        return $this->redirectToRoute('app_admin_trips');
    }

    #[Route('/bookings', name: 'app_admin_bookings', methods: ['GET'])]
    public function bookings(BookingRepository $bookingRepository): Response
    {
        return $this->render('admin/bookings.html.twig', [
            'bookings' => $bookingRepository->findBy([], ['bookedAt' => 'DESC']),
        ]);
    }

    #[Route('/users', name: 'app_admin_users', methods: ['GET'])]
    public function users(UserRepository $userRepository): Response
    {
        $drivers = [];
        $passengers = [];
        $admins = [];

        foreach ($userRepository->findBy([], ['createdAt' => 'DESC']) as $user) {
            $roles = $user->getRoles();
            if (in_array('ROLE_ADMIN', $roles, true)) {
                $admins[] = $user;
                continue;
            }
            if (in_array('ROLE_DRIVER', $roles, true)) {
                $drivers[] = $user;
            } else {
                $passengers[] = $user;
            }
        }

        return $this->render('admin/users.html.twig', [
            'drivers' => $drivers,
            'passengers' => $passengers,
            'admins' => $admins,
        ]);
    }

    #[Route('/users/{id}/toggle-verified', name: 'app_admin_user_toggle_verified', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function toggleVerified(User $user, Request $request, EntityManagerInterface $entityManager): Response
    {
        if ($this->isCsrfTokenValid('admin_user_' . $user->getId(), (string) $request->request->get('_token'))) {
            $user->setIsVerified(!$user->isVerified());
            $entityManager->flush();
            $this->addFlash('info', sprintf('Statut vérifié mis à jour pour %s.', $user->getFullName()));
        }

        return $this->redirectToRoute('app_admin_users');
    }

    #[Route('/users/{id}/toggle-suspended', name: 'app_admin_user_toggle_suspended', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function toggleSuspended(
        User $user,
        Request $request,
        AdminUserManagementService $userManagementService,
    ): Response {
        if (!$this->isCsrfTokenValid('admin_suspend_user_' . $user->getId(), (string) $request->request->get('_token'))) {
            $this->addFlash('danger', 'Jeton de sécurité invalide.');

            return $this->redirectToRoute('app_admin_users');
        }

        /** @var User $admin */
        $admin = $this->getUser();

        try {
            $updated = $userManagementService->toggleSuspended($user, $admin);
            $this->addFlash(
                $updated->isSuspended() ? 'warning' : 'success',
                sprintf(
                    'Compte de %s %s.',
                    $updated->getFullName(),
                    $updated->isSuspended() ? 'suspendu' : 'réactivé'
                )
            );
        } catch (CovoiturageDomainException $e) {
            $this->addFlash('danger', $e->getMessage());
        }

        return $this->redirectToRoute('app_admin_users');
    }

    #[Route('/users/{id}/delete', name: 'app_admin_user_delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function deleteUser(
        User $user,
        Request $request,
        AdminUserManagementService $userManagementService,
    ): Response {
        if (!$this->isCsrfTokenValid('admin_delete_user_' . $user->getId(), (string) $request->request->get('_token'))) {
            $this->addFlash('danger', 'Jeton de sécurité invalide.');

            return $this->redirectToRoute('app_admin_users');
        }

        /** @var User $admin */
        $admin = $this->getUser();
        $fullName = $user->getFullName();

        try {
            $userManagementService->deleteUser($user, $admin);
            $this->addFlash('info', sprintf('Le compte de %s et ses données associées ont été supprimés.', $fullName));
        } catch (CovoiturageDomainException $e) {
            $this->addFlash('danger', $e->getMessage());
        }

        return $this->redirectToRoute('app_admin_users');
    }

    #[Route('/reviews', name: 'app_admin_reviews', methods: ['GET'])]
    public function reviews(ReviewRepository $reviewRepository): Response
    {
        return $this->render('admin/reviews.html.twig', [
            'reviews' => $reviewRepository->findBy([], ['createdAt' => 'DESC']),
        ]);
    }

    #[Route('/reviews/{id}/delete', name: 'app_admin_review_delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function deleteReview(
        Review $review,
        Request $request,
        ReviewRepository $reviewRepository,
        EntityManagerInterface $entityManager,
    ): Response {
        if ($this->isCsrfTokenValid('admin_review_' . $review->getId(), (string) $request->request->get('_token'))) {
            $target = $review->getTarget();
            $entityManager->remove($review);
            $entityManager->flush();

            if ($target !== null) {
                $stats = $reviewRepository->computeStatsForUser($target);
                $target->setAverageRating($stats['avg'])->setRatingsCount($stats['count']);
                $entityManager->flush();
            }

            $this->addFlash('info', 'Avis supprimé et note recalculée.');
        }

        return $this->redirectToRoute('app_admin_reviews');
    }
}
