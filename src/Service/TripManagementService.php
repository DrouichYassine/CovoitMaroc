<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Trip;
use App\Entity\User;
use App\Enum\BookingStatus;
use App\Enum\TripStatus;
use App\Exception\TripModificationLockedException;
use Doctrine\ORM\EntityManagerInterface;

final class TripManagementService
{
    public const MAX_SCHEDULE_SHIFT_MINUTES_WHEN_BOOKED = 15;

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    public function hasActiveBookings(Trip $trip): bool
    {
        foreach ($trip->getBookings() as $booking) {
            if ($booking->getStatus() === BookingStatus::CONFIRMED) {
                return true;
            }
        }

        return false;
    }

    /**
     * Validates structural and schedule updates on an existing trip.
     *
     * @param list<array{stopId?: int|null, cityId: int, meetingPoint: string, departureAt: \DateTimeImmutable, cumulativePriceMad: int}> $submittedStops
     */
    public function assertCanModifyStops(Trip $trip, array $submittedStops): void
    {
        if ($trip->getStatus() !== TripStatus::PUBLISHED) {
            throw new TripModificationLockedException('Seul un trajet publié peut être modifié.');
        }

        if (!$this->hasActiveBookings($trip)) {
            return;
        }

        $existingStops = $trip->getStops()->getValues();
        if (count($submittedStops) !== count($existingStops)) {
            throw new TripModificationLockedException(
                'Impossible d\'ajouter ou supprimer une étape car des réservations sont déjà confirmées.'
            );
        }

        foreach ($existingStops as $index => $existingStop) {
            $submitted = $submittedStops[$index] ?? null;
            if ($submitted === null || (int) $submitted['cityId'] !== $existingStop->getCity()?->getId()) {
                throw new TripModificationLockedException(
                    'Impossible de modifier l\'ordre ou les villes des étapes une fois des places réservées.'
                );
            }

            $diffMinutes = abs($submitted['departureAt']->getTimestamp() - $existingStop->getDepartureAt()->getTimestamp()) / 60;
            if ($diffMinutes > self::MAX_SCHEDULE_SHIFT_MINUTES_WHEN_BOOKED) {
                throw new TripModificationLockedException(sprintf(
                    'Décalage horaire trop important (%d min) avec des passagers confirmés (max ±%d min). Annulez le trajet si nécessaire.',
                    (int) round($diffMinutes),
                    self::MAX_SCHEDULE_SHIFT_MINUTES_WHEN_BOOKED
                ));
            }
        }
    }

    public function startTrip(Trip $trip, User $driver): Trip
    {
        $this->assertDriver($trip, $driver);
        if ($trip->getStatus() !== TripStatus::PUBLISHED) {
            throw new TripModificationLockedException('Ce trajet ne peut pas démarrer depuis son état actuel.');
        }

        $trip->setStatus(TripStatus::IN_PROGRESS);
        $this->entityManager->flush();

        return $trip;
    }

    public function completeTrip(Trip $trip, User $driver): Trip
    {
        $this->assertDriver($trip, $driver);
        if (!in_array($trip->getStatus(), [TripStatus::PUBLISHED, TripStatus::IN_PROGRESS], true)) {
            throw new TripModificationLockedException('Ce trajet ne peut pas être marqué comme terminé.');
        }

        return $this->entityManager->wrapInTransaction(function () use ($trip): Trip {
            $trip->setStatus(TripStatus::COMPLETED);

            foreach ($trip->getBookings() as $booking) {
                if ($booking->getStatus() === BookingStatus::CONFIRMED) {
                    $booking->setStatus(BookingStatus::COMPLETED);
                }
            }

            $this->entityManager->flush();

            return $trip;
        });
    }

    private function assertDriver(Trip $trip, User $driver): void
    {
        $isOwner = $trip->getDriver()?->getId() === $driver->getId();
        $isAdmin = in_array('ROLE_ADMIN', $driver->getRoles(), true);
        if (!$isOwner && !$isAdmin) {
            throw new TripModificationLockedException('Action réservée au conducteur du trajet.');
        }
    }
}
