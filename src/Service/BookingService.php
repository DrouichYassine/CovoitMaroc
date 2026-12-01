<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Booking;
use App\Entity\Trip;
use App\Entity\TripStop;
use App\Entity\User;
use App\Enum\BookingStatus;
use App\Enum\PaymentStatus;
use App\Enum\TripStatus;
use App\Exception\CannotBookOwnTripException;
use App\Exception\CovoiturageDomainException;
use App\Exception\InsufficientSeatsException;
use App\Repository\BookingRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;

final class BookingService
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly BookingRepository $bookingRepository,
        private readonly SeatAvailabilityService $seatAvailabilityService,
    ) {
    }

    /**
     * Books seats on a sub-segment [departureStop, arrivalStop) under a pessimistic write lock on Trip.
     */
    public function book(
        User $passenger,
        int $tripId,
        int $departureStopId,
        int $arrivalStopId,
        int $seatsBooked,
        ?\DateTimeImmutable $now = null,
    ): Booking {
        if ($seatsBooked < 1) {
            throw new \InvalidArgumentException('Le nombre de places réservées doit être au moins égal à 1.');
        }

        $now ??= new \DateTimeImmutable();

        return $this->entityManager->wrapInTransaction(function () use (
            $passenger,
            $tripId,
            $departureStopId,
            $arrivalStopId,
            $seatsBooked,
            $now,
        ): Booking {
            $trip = $this->entityManager->find(Trip::class, $tripId, LockMode::PESSIMISTIC_WRITE);
            if (!$trip instanceof Trip) {
                throw new \InvalidArgumentException('Trajet introuvable.');
            }

            if ($trip->getDriver()?->getId() === $passenger->getId()) {
                throw new CannotBookOwnTripException();
            }

            if ($trip->getStatus() !== TripStatus::PUBLISHED) {
                throw new class('Ce trajet n\'est plus ouvert à la réservation.') extends CovoiturageDomainException {};
            }

            $departureStop = $this->entityManager->find(TripStop::class, $departureStopId);
            $arrivalStop = $this->entityManager->find(TripStop::class, $arrivalStopId);

            if (
                !$departureStop instanceof TripStop
                || !$arrivalStop instanceof TripStop
                || $departureStop->getTrip()?->getId() !== $trip->getId()
                || $arrivalStop->getTrip()?->getId() !== $trip->getId()
            ) {
                throw new \InvalidArgumentException('Les étapes choisies ne correspondent pas à ce trajet.');
            }

            if ($departureStop->getStopOrder() >= $arrivalStop->getStopOrder()) {
                throw new \InvalidArgumentException('L\'étape d\'arrivée doit se situer après l\'étape de départ.');
            }

            if ($departureStop->getDepartureAt() <= $now) {
                throw new class('Le départ de cette étape est déjà passé.') extends CovoiturageDomainException {};
            }

            $activeBookings = $this->bookingRepository->findActiveForTrip($trip);
            $availableSeats = $this->seatAvailabilityService->getAvailableSeats(
                $trip,
                $departureStop,
                $arrivalStop,
                $activeBookings
            );

            if ($seatsBooked > $availableSeats) {
                throw new InsufficientSeatsException($seatsBooked, $availableSeats);
            }

            $unitPriceMad = max(0, $arrivalStop->getCumulativePriceMad() - $departureStop->getCumulativePriceMad());
            $totalPriceMad = $unitPriceMad * $seatsBooked;

            $booking = (new Booking())
                ->setReference($this->generateReference($now))
                ->setTrip($trip)
                ->setPassenger($passenger)
                ->setDepartureStop($departureStop)
                ->setArrivalStop($arrivalStop)
                ->setSeatsBooked($seatsBooked)
                ->setUnitPriceMad($unitPriceMad)
                ->setTotalPriceMad($totalPriceMad)
                ->setStatus(BookingStatus::CONFIRMED)
                ->setPaymentStatus(PaymentStatus::PAID_SIMULATED)
                ->setRefundAmountMad(0)
                ->setBookedAt($now);

            $trip->addBooking($booking);
            $this->entityManager->persist($booking);
            $this->entityManager->flush();

            return $booking;
        });
    }

    private function generateReference(\DateTimeImmutable $now): string
    {
        return sprintf('COV-%s-%s', $now->format('Ymd'), strtoupper(bin2hex(random_bytes(3))));
    }
}
