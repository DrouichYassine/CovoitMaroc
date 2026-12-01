<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Booking;
use App\Entity\Trip;
use App\Entity\TripStop;

final class SeatAvailabilityService
{
    /**
     * Computes occupied seat counts for each atomic leg [k, k+1) of a trip.
     *
     * @param iterable<Booking>|null $bookings
     * @return array<int, int> map of legIndex => occupiedSeats
     */
    public function getOccupiedSeatsByLeg(Trip $trip, ?iterable $bookings = null): array
    {
        $stopsCount = $trip->getStops()->count();
        if ($stopsCount < 2) {
            return [];
        }

        $occupied = [];
        for ($k = 0; $k < $stopsCount - 1; ++$k) {
            $occupied[$k] = 0;
        }

        $sourceBookings = $bookings ?? $trip->getBookings();
        foreach ($sourceBookings as $booking) {
            if (!$booking->getStatus()->isActiveSeatsHolding()) {
                continue;
            }

            $fromOrder = $booking->getDepartureStop()?->getStopOrder();
            $toOrder = $booking->getArrivalStop()?->getStopOrder();
            if ($fromOrder === null || $toOrder === null || $fromOrder >= $toOrder) {
                continue;
            }

            for ($k = $fromOrder; $k < $toOrder; ++$k) {
                $occupied[$k] = ($occupied[$k] ?? 0) + $booking->getSeatsBooked();
            }
        }

        return $occupied;
    }

    /**
     * Returns the maximum number of seats available across all legs in [from, to).
     *
     * @param iterable<Booking>|null $bookings
     */
    public function getAvailableSeats(Trip $trip, TripStop $from, TripStop $to, ?iterable $bookings = null): int
    {
        if ($from->getTrip()?->getId() !== $trip->getId() || $to->getTrip()?->getId() !== $trip->getId()) {
            throw new \InvalidArgumentException('Les étapes sélectionnées n\'appartiennent pas à ce trajet.');
        }

        $fromOrder = $from->getStopOrder();
        $toOrder = $to->getStopOrder();
        if ($fromOrder >= $toOrder) {
            throw new \InvalidArgumentException('L\'étape d\'arrivée doit être postérieure à l\'étape de départ.');
        }

        $occupiedByLeg = $this->getOccupiedSeatsByLeg($trip, $bookings);
        $maxOccupied = 0;

        for ($k = $fromOrder; $k < $toOrder; ++$k) {
            $maxOccupied = max($maxOccupied, $occupiedByLeg[$k] ?? 0);
        }

        return max(0, $trip->getTotalSeats() - $maxOccupied);
    }

    /**
     * Returns leg-by-leg occupancy details for display in trip details and driver dashboard.
     *
     * @param iterable<Booking>|null $bookings
     * @return list<array{legIndex: int, fromStop: TripStop, toStop: TripStop, occupiedSeats: int, availableSeats: int}>
     */
    public function getSegmentBreakdown(Trip $trip, ?iterable $bookings = null): array
    {
        $stops = $trip->getStops()->getValues();
        $occupiedByLeg = $this->getOccupiedSeatsByLeg($trip, $bookings);
        $breakdown = [];

        for ($k = 0, $max = count($stops) - 1; $k < $max; ++$k) {
            $occupied = $occupiedByLeg[$k] ?? 0;
            $breakdown[] = [
                'legIndex' => $k,
                'fromStop' => $stops[$k],
                'toStop' => $stops[$k + 1],
                'occupiedSeats' => $occupied,
                'availableSeats' => max(0, $trip->getTotalSeats() - $occupied),
            ];
        }

        return $breakdown;
    }
}
