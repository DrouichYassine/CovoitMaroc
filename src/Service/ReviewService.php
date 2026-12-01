<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Booking;
use App\Entity\Review;
use App\Entity\User;
use App\Enum\BookingStatus;
use App\Enum\ReviewDirection;
use App\Enum\TripStatus;
use App\Exception\ReviewNotAllowedException;
use App\Repository\ReviewRepository;
use Doctrine\ORM\EntityManagerInterface;

final class ReviewService
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly ReviewRepository $reviewRepository,
    ) {
    }

    public function submitReview(Booking $booking, User $author, int $rating, ?string $comment = null): Review
    {
        if ($rating < 1 || $rating > 5) {
            throw new \InvalidArgumentException('La note doit être comprise entre 1 et 5.');
        }

        $trip = $booking->getTrip();
        if ($trip === null || $trip->getStatus() !== TripStatus::COMPLETED) {
            throw new ReviewNotAllowedException('Un avis ne peut être déposé qu\'après un trajet effectué.');
        }

        if (!in_array($booking->getStatus(), [BookingStatus::COMPLETED, BookingStatus::CONFIRMED], true)) {
            throw new ReviewNotAllowedException('Impossible de déposer un avis sur une réservation annulée.');
        }

        $passenger = $booking->getPassenger();
        $driver = $trip->getDriver();
        if ($passenger === null || $driver === null) {
            throw new ReviewNotAllowedException('Participants introuvables.');
        }

        if ($author->getId() === $passenger->getId()) {
            $direction = ReviewDirection::PASSENGER_TO_DRIVER;
            $target = $driver;
        } elseif ($author->getId() === $driver->getId()) {
            $direction = ReviewDirection::DRIVER_TO_PASSENGER;
            $target = $passenger;
        } else {
            throw new ReviewNotAllowedException('Vous n\'avez pas participé à cette réservation.');
        }

        $existing = $this->reviewRepository->findOneBy([
            'booking' => $booking,
            'direction' => $direction,
        ]);
        if ($existing !== null) {
            throw new ReviewNotAllowedException('Vous avez déjà déposé un avis pour cette réservation.');
        }

        return $this->entityManager->wrapInTransaction(function () use (
            $trip,
            $booking,
            $author,
            $target,
            $direction,
            $rating,
            $comment,
        ): Review {
            $review = (new Review())
                ->setTrip($trip)
                ->setBooking($booking)
                ->setAuthor($author)
                ->setTarget($target)
                ->setDirection($direction)
                ->setRating($rating)
                ->setComment($comment);

            $this->entityManager->persist($review);
            $this->entityManager->flush();

            $stats = $this->reviewRepository->computeStatsForUser($target);
            $target
                ->setAverageRating($stats['avg'])
                ->setRatingsCount($stats['count']);

            $this->entityManager->flush();

            return $review;
        });
    }
}
