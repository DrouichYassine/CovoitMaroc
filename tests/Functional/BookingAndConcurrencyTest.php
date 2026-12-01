<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Exception\CannotBookOwnTripException;
use App\Exception\InsufficientSeatsException;
use App\Service\BookingService;
use App\Service\SeatAvailabilityService;

final class BookingAndConcurrencyTest extends DatabaseTestCase
{
    public function testMultiStopBookingAndOverbookingPrevention(): void
    {
        $driver = $this->createUser('driver@test.ma', 'Salma', 'Driver');
        $p1 = $this->createUser('p1@test.ma', 'Nadia', 'One');
        $p2 = $this->createUser('p2@test.ma', 'Omar', 'Two');
        $p3 = $this->createUser('p3@test.ma', 'Karim', 'Three');

        $agadir = $this->createCity('Agadir', 'agadir', 30.4278, -9.5981);
        $essaouira = $this->createCity('Essaouira', 'essaouira', 31.5085, -9.7595);
        $marrakech = $this->createCity('Marrakech', 'marrakech', 31.6295, -7.9811);

        $vehicle = $this->createVehicle($driver, 3);
        $base = new \DateTimeImmutable('+3 days 08:00');
        $trip = $this->createMultiStopTrip($driver, $vehicle, [
            [$agadir, $base, 0],
            [$essaouira, $base->modify('+2 hours'), 80],
            [$marrakech, $base->modify('+4 hours'), 160],
        ], 3);

        $stops = $trip->getStops()->getValues();

        /** @var BookingService $bookingService */
        $bookingService = static::getContainer()->get(BookingService::class);
        /** @var SeatAvailabilityService $availabilityService */
        $availabilityService = static::getContainer()->get(SeatAvailabilityService::class);

        // P1 books 2 seats on Agadir -> Essaouira
        $b1 = $bookingService->book($p1, (int) $trip->getId(), (int) $stops[0]->getId(), (int) $stops[1]->getId(), 2);
        self::assertSame(160, $b1->getTotalPriceMad());

        // P2 can still book ALL 3 seats on Essaouira -> Marrakech!
        $b2 = $bookingService->book($p2, (int) $trip->getId(), (int) $stops[1]->getId(), (int) $stops[2]->getId(), 3);
        self::assertSame(240, $b2->getTotalPriceMad());

        // Now Agadir -> Marrakech has 0 seats left because leg [1,2) is full (3/3)
        self::assertSame(0, $availabilityService->getAvailableSeats($trip, $stops[0], $stops[2]));
        self::assertSame(1, $availabilityService->getAvailableSeats($trip, $stops[0], $stops[1]));

        // P3 trying to book Agadir -> Marrakech must fail with InsufficientSeatsException
        $this->expectException(InsufficientSeatsException::class);
        $bookingService->book($p3, (int) $trip->getId(), (int) $stops[0]->getId(), (int) $stops[2]->getId(), 1);
    }

    public function testDriverCannotBookOwnTrip(): void
    {
        $driver = $this->createUser('driver2@test.ma', 'Youssef', 'Driver');
        $agadir = $this->createCity('Agadir', 'agadir', 30.4278, -9.5981);
        $marrakech = $this->createCity('Marrakech', 'marrakech', 31.6295, -7.9811);
        $vehicle = $this->createVehicle($driver, 3);

        $base = new \DateTimeImmutable('+2 days 09:00');
        $trip = $this->createMultiStopTrip($driver, $vehicle, [
            [$agadir, $base, 0],
            [$marrakech, $base->modify('+3 hours'), 115],
        ], 3);
        $stops = $trip->getStops()->getValues();

        /** @var BookingService $bookingService */
        $bookingService = static::getContainer()->get(BookingService::class);

        $this->expectException(CannotBookOwnTripException::class);
        $bookingService->book($driver, (int) $trip->getId(), (int) $stops[0]->getId(), (int) $stops[1]->getId(), 1);
    }

    public function testLastSeatRaceDoesNotOverbook(): void
    {
        $driver = $this->createUser('driver3@test.ma', 'Driver', 'Race');
        $p1 = $this->createUser('race1@test.ma', 'Race', 'One');
        $p2 = $this->createUser('race2@test.ma', 'Race', 'Two');
        $agadir = $this->createCity('Agadir', 'agadir', 30.4278, -9.5981);
        $marrakech = $this->createCity('Marrakech', 'marrakech', 31.6295, -7.9811);
        $vehicle = $this->createVehicle($driver, 1);

        $base = new \DateTimeImmutable('+2 days 10:00');
        $trip = $this->createMultiStopTrip($driver, $vehicle, [
            [$agadir, $base, 0],
            [$marrakech, $base->modify('+3 hours'), 115],
        ], 1);
        $stops = $trip->getStops()->getValues();

        /** @var BookingService $bookingService */
        $bookingService = static::getContainer()->get(BookingService::class);

        $bookingService->book($p1, (int) $trip->getId(), (int) $stops[0]->getId(), (int) $stops[1]->getId(), 1);

        $this->expectException(InsufficientSeatsException::class);
        $bookingService->book($p2, (int) $trip->getId(), (int) $stops[0]->getId(), (int) $stops[1]->getId(), 1);
    }
}
