<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Booking;
use App\Entity\Review;
use App\Entity\Trip;
use App\Entity\TripRequest;
use App\Entity\User;
use App\Entity\Vehicle;
use App\Exception\CovoiturageDomainException;
use App\Repository\ReviewRepository;
use Doctrine\ORM\EntityManagerInterface;

final class AdminUserManagementService
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly ReviewRepository $reviewRepository,
    ) {
    }

    public function toggleSuspended(User $target, User $actor): User
    {
        $this->assertCanManage($target, $actor);

        $target->setIsSuspended(!$target->isSuspended());
        $this->entityManager->flush();

        return $target;
    }

    public function deleteUser(User $target, User $actor): void
    {
        $this->assertCanManage($target, $actor);

        $this->entityManager->wrapInTransaction(function () use ($target): void {
            $affectedRatingUserIds = [];

            // 1. Detach accepted TripRequests where target was the accepting driver
            $acceptedRequests = $this->entityManager->getRepository(TripRequest::class)
                ->findBy(['acceptedByDriver' => $target]);
            foreach ($acceptedRequests as $req) {
                $req->setAcceptedByDriver(null);
            }

            // 2. Collect all trips driven by target & bookings involving target or target's trips
            $drivenTrips = $this->entityManager->getRepository(Trip::class)->findBy(['driver' => $target]);
            $passengerBookings = $this->entityManager->getRepository(Booking::class)->findBy(['passenger' => $target]);

            $bookingsToDelete = [];
            foreach ($passengerBookings as $b) {
                $bookingsToDelete[(int) $b->getId()] = $b;
            }
            foreach ($drivenTrips as $trip) {
                foreach ($trip->getBookings() as $b) {
                    $bookingsToDelete[(int) $b->getId()] = $b;
                }
            }

            // 3. Delete all reviews tied to target or those bookings/trips, tracking users whose ratings must be recomputed
            $reviewsToDelete = [];
            foreach ($this->entityManager->getRepository(Review::class)->findBy(['author' => $target]) as $r) {
                $reviewsToDelete[(int) $r->getId()] = $r;
            }
            foreach ($this->entityManager->getRepository(Review::class)->findBy(['target' => $target]) as $r) {
                $reviewsToDelete[(int) $r->getId()] = $r;
            }
            if ($bookingsToDelete !== []) {
                $bookingReviews = $this->entityManager->getRepository(Review::class)
                    ->findBy(['booking' => array_values($bookingsToDelete)]);
                foreach ($bookingReviews as $r) {
                    $reviewsToDelete[(int) $r->getId()] = $r;
                }
            }

            foreach ($reviewsToDelete as $review) {
                $reviewTarget = $review->getTarget();
                if ($reviewTarget !== null && $reviewTarget->getId() !== $target->getId()) {
                    $affectedRatingUserIds[(int) $reviewTarget->getId()] = $reviewTarget;
                }
                $this->entityManager->remove($review);
            }
            $this->entityManager->flush();

            // 4. Delete bookings (both as passenger and on target's driven trips)
            foreach ($bookingsToDelete as $booking) {
                $this->entityManager->remove($booking);
            }
            $this->entityManager->flush();

            // 5. Delete trips driven by target (cascades TripStop)
            foreach ($drivenTrips as $trip) {
                $linkedRequest = $this->entityManager->getRepository(TripRequest::class)
                    ->findOneBy(['createdTrip' => $trip]);
                if ($linkedRequest !== null) {
                    $linkedRequest->setCreatedTrip(null);
                }
                $this->entityManager->remove($trip);
            }

            // 6. Delete TripRequests authored by target and Vehicles owned by target
            foreach ($this->entityManager->getRepository(TripRequest::class)->findBy(['passenger' => $target]) as $req) {
                $this->entityManager->remove($req);
            }
            foreach ($this->entityManager->getRepository(Vehicle::class)->findBy(['owner' => $target]) as $vehicle) {
                $this->entityManager->remove($vehicle);
            }

            $this->entityManager->flush();

            // 7. Delete the user
            $this->entityManager->remove($target);
            $this->entityManager->flush();

            // 8. Recompute ratings for any remaining users whose reviews were removed
            foreach ($affectedRatingUserIds as $otherUser) {
                $stats = $this->reviewRepository->computeStatsForUser($otherUser);
                $otherUser->setAverageRating($stats['avg'])->setRatingsCount($stats['count']);
            }
            $this->entityManager->flush();
        });
    }

    private function assertCanManage(User $target, User $actor): void
    {
        if ($target->getId() === $actor->getId()) {
            throw new class('Vous ne pouvez pas suspendre ou supprimer votre propre compte administrateur.') extends CovoiturageDomainException {};
        }

        if (in_array('ROLE_ADMIN', $target->getRoles(), true)) {
            throw new class('Impossible de suspendre ou supprimer un autre compte administrateur.') extends CovoiturageDomainException {};
        }
    }
}
