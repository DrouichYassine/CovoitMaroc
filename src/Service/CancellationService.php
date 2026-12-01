<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Booking;
use App\Entity\Trip;
use App\Entity\User;
use App\Enum\BookingStatus;
use App\Enum\PaymentStatus;
use App\Enum\TripStatus;
use App\Exception\CancellationNotAllowedException;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;

final class CancellationService
{
    public const FULL_REFUND_HOURS = 24;
    public const PARTIAL_REFUND_HOURS = 2;

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * Computes the refund outcome for a passenger cancellation at a given instant.
     *
     * @return array{
     *   canCancel: bool,
     *   reason: ?string,
     *   paymentStatus: PaymentStatus,
     *   refundPercent: int,
     *   refundAmountMad: int
     * }
     */
    public function previewPassengerRefund(Booking $booking, ?\DateTimeImmutable $now = null): array
    {
        $now ??= new \DateTimeImmutable();

        if ($booking->getStatus() !== BookingStatus::CONFIRMED) {
            return [
                'canCancel' => false,
                'reason' => 'Seule une réservation confirmée peut être annulée.',
                'paymentStatus' => $booking->getPaymentStatus(),
                'refundPercent' => 0,
                'refundAmountMad' => 0,
            ];
        }

        $trip = $booking->getTrip();
        if ($trip === null || $trip->getStatus() !== TripStatus::PUBLISHED) {
            return [
                'canCancel' => false,
                'reason' => 'Le trajet n\'est plus annulable.',
                'paymentStatus' => $booking->getPaymentStatus(),
                'refundPercent' => 0,
                'refundAmountMad' => 0,
            ];
        }

        $departureAt = $booking->getDepartureStop()?->getDepartureAt();
        if ($departureAt === null || $now >= $departureAt) {
            return [
                'canCancel' => false,
                'reason' => 'Impossible d\'annuler après l\'heure de départ.',
                'paymentStatus' => PaymentStatus::NO_REFUND,
                'refundPercent' => 0,
                'refundAmountMad' => 0,
            ];
        }

        $secondsBeforeDeparture = $departureAt->getTimestamp() - $now->getTimestamp();
        $hoursBeforeDeparture = $secondsBeforeDeparture / 3600;

        if ($hoursBeforeDeparture > self::FULL_REFUND_HOURS) {
            return [
                'canCancel' => true,
                'reason' => null,
                'paymentStatus' => PaymentStatus::REFUNDED_FULL,
                'refundPercent' => 100,
                'refundAmountMad' => $booking->getTotalPriceMad(),
            ];
        }

        if ($hoursBeforeDeparture >= self::PARTIAL_REFUND_HOURS) {
            return [
                'canCancel' => true,
                'reason' => null,
                'paymentStatus' => PaymentStatus::REFUNDED_PARTIAL,
                'refundPercent' => 50,
                'refundAmountMad' => (int) round($booking->getTotalPriceMad() * 0.5),
            ];
        }

        return [
            'canCancel' => true,
            'reason' => null,
            'paymentStatus' => PaymentStatus::NO_REFUND,
            'refundPercent' => 0,
            'refundAmountMad' => 0,
        ];
    }

    public function cancelByPassenger(
        int $bookingId,
        User $actor,
        ?string $reason = null,
        ?\DateTimeImmutable $now = null,
    ): Booking {
        $now ??= new \DateTimeImmutable();

        return $this->entityManager->wrapInTransaction(function () use ($bookingId, $actor, $reason, $now): Booking {
            $booking = $this->entityManager->find(Booking::class, $bookingId);
            if (!$booking instanceof Booking || $booking->getTrip() === null) {
                throw new \InvalidArgumentException('Réservation introuvable.');
            }

            // Lock parent trip to serialize concurrent seat releases / new bookings.
            $this->entityManager->find(Trip::class, $booking->getTrip()->getId(), LockMode::PESSIMISTIC_WRITE);

            $isOwner = $booking->getPassenger()?->getId() === $actor->getId();
            $isAdmin = in_array('ROLE_ADMIN', $actor->getRoles(), true);
            if (!$isOwner && !$isAdmin) {
                throw new CancellationNotAllowedException('Vous n\'êtes pas autorisé à annuler cette réservation.');
            }

            $preview = $this->previewPassengerRefund($booking, $now);
            if (!$preview['canCancel']) {
                throw new CancellationNotAllowedException($preview['reason'] ?? 'Annulation impossible.');
            }

            $booking
                ->setStatus(BookingStatus::CANCELLED_BY_PASSENGER)
                ->setPaymentStatus($preview['paymentStatus'])
                ->setRefundAmountMad($preview['refundAmountMad'])
                ->setCancelledAt($now)
                ->setCancellationReason($reason !== null && trim($reason) !== '' ? trim($reason) : 'Annulée par le passager');

            $this->entityManager->flush();

            return $booking;
        });
    }

    public function cancelTripByDriver(
        int $tripId,
        User $driver,
        ?string $reason = null,
        ?\DateTimeImmutable $now = null,
    ): Trip {
        $now ??= new \DateTimeImmutable();

        return $this->entityManager->wrapInTransaction(function () use ($tripId, $driver, $reason, $now): Trip {
            $trip = $this->entityManager->find(Trip::class, $tripId, LockMode::PESSIMISTIC_WRITE);
            if (!$trip instanceof Trip) {
                throw new \InvalidArgumentException('Trajet introuvable.');
            }

            $isOwner = $trip->getDriver()?->getId() === $driver->getId();
            $isAdmin = in_array('ROLE_ADMIN', $driver->getRoles(), true);
            if (!$isOwner && !$isAdmin) {
                throw new CancellationNotAllowedException('Vous n\'êtes pas autorisé à annuler ce trajet.');
            }

            if ($trip->getStatus() !== TripStatus::PUBLISHED) {
                throw new CancellationNotAllowedException('Seul un trajet publié peut être annulé.');
            }

            $trip
                ->setStatus(TripStatus::CANCELLED)
                ->setCancelledAt($now)
                ->setCancellationReason($reason !== null && trim($reason) !== '' ? trim($reason) : 'Trajet annulé par le conducteur');

            $trip->getDriver()?->incrementDriverCancellationsCount();

            foreach ($trip->getBookings() as $booking) {
                if ($booking->getStatus() === BookingStatus::CONFIRMED) {
                    $booking
                        ->setStatus(BookingStatus::CANCELLED_BY_DRIVER)
                        ->setPaymentStatus(PaymentStatus::REFUNDED_FULL)
                        ->setRefundAmountMad($booking->getTotalPriceMad())
                        ->setCancelledAt($now)
                        ->setCancellationReason('Trajet annulé par le conducteur (remboursement intégral)');
                }
            }

            $this->entityManager->flush();

            return $trip;
        });
    }
}
