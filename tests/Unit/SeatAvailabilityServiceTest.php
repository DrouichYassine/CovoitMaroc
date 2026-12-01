<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Entity\Booking;
use App\Entity\City;
use App\Entity\Trip;
use App\Entity\TripStop;
use App\Enum\BookingStatus;
use App\Service\SeatAvailabilityService;
use PHPUnit\Framework\TestCase;

final class SeatAvailabilityServiceTest extends TestCase
{
    private SeatAvailabilityService $service;

    protected function setUp(): void
    {
        $this->service = new SeatAvailabilityService();
    }

    public function testSegmentSeatReuseAndOverlapCalculation(): void
    {
        [$trip, $stops] = $this->createFourStopTrip(3);

        // Passenger A books 2 seats on Agadir (0) -> Essaouira (1)
        $b1 = $this->makeBooking($trip, $stops[0], $stops[1], 2, BookingStatus::CONFIRMED);
        // Passenger B books 1 seat on Marrakech (2) -> Casablanca (3)
        $b2 = $this->makeBooking($trip, $stops[2], $stops[3], 1, BookingStatus::CONFIRMED);

        $bookings = [$b1, $b2];

        // Leg [0,1) has 2 occupied -> 1 free
        self::assertSame(1, $this->service->getAvailableSeats($trip, $stops[0], $stops[1], $bookings));
        // Leg [1,2) has 0 occupied -> 3 free! (Reselling freed seats)
        self::assertSame(3, $this->service->getAvailableSeats($trip, $stops[1], $stops[2], $bookings));
        // Segment [1,3) spans [1,2)=0 and [2,3)=1 -> max occupied is 1 -> 2 free
        self::assertSame(2, $this->service->getAvailableSeats($trip, $stops[1], $stops[3], $bookings));
        // Full route [0,3) spans max(2, 0, 1) = 2 -> 1 free
        self::assertSame(1, $this->service->getAvailableSeats($trip, $stops[0], $stops[3], $bookings));
    }

    public function testCancelledBookingsReleaseSeats(): void
    {
        [$trip, $stops] = $this->createFourStopTrip(3);

        $cancelledByPassenger = $this->makeBooking($trip, $stops[0], $stops[3], 3, BookingStatus::CANCELLED_BY_PASSENGER);
        $cancelledByDriver = $this->makeBooking($trip, $stops[0], $stops[2], 2, BookingStatus::CANCELLED_BY_DRIVER);

        self::assertSame(3, $this->service->getAvailableSeats(
            $trip,
            $stops[0],
            $stops[3],
            [$cancelledByPassenger, $cancelledByDriver]
        ));
    }

    /** @return array{0: Trip, 1: list<TripStop>} */
    private function createFourStopTrip(int $totalSeats): array
    {
        $trip = (new Trip())->setTotalSeats($totalSeats);
        $setId = static function (object $entity, int $id): void {
            $ref = new \ReflectionProperty($entity, 'id');
            $ref->setValue($entity, $id);
        };
        $setId($trip, 1);

        $stops = [];
        foreach (['Agadir', 'Essaouira', 'Marrakech', 'Casablanca'] as $order => $name) {
            $city = (new City())->setName($name)->setSlug(strtolower($name));
            $stop = (new TripStop())
                ->setCity($city)
                ->setStopOrder($order)
                ->setCumulativePriceMad($order * 80);
            $trip->addStop($stop);
            $setId($stop, $order + 10);
            $stops[] = $stop;
        }

        return [$trip, $stops];
    }

    private function makeBooking(
        Trip $trip,
        TripStop $from,
        TripStop $to,
        int $seats,
        BookingStatus $status,
    ): Booking {
        return (new Booking())
            ->setTrip($trip)
            ->setDepartureStop($from)
            ->setArrivalStop($to)
            ->setSeatsBooked($seats)
            ->setStatus($status);
    }
}
