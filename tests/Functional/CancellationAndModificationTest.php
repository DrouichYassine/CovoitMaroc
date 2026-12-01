<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Enum\BookingStatus;
use App\Enum\PaymentStatus;
use App\Enum\TripStatus;
use App\Exception\CancellationNotAllowedException;
use App\Exception\TripModificationLockedException;
use App\Service\BookingService;
use App\Service\CancellationService;
use App\Service\SeatAvailabilityService;
use App\Service\TripManagementService;

final class CancellationAndModificationTest extends DatabaseTestCase
{
    public function testPassengerCancellationTiersAndSeatRelease(): void
    {
        $driver = $this->createUser('d@test.ma', 'D', 'Test');
        $p1 = $this->createUser('p1@test.ma', 'P1', 'Test');
        $p2 = $this->createUser('p2@test.ma', 'P2', 'Test');
        $p3 = $this->createUser('p3@test.ma', 'P3', 'Test');
        $agadir = $this->createCity('Agadir', 'agadir', 30.4278, -9.5981);
        $marrakech = $this->createCity('Marrakech', 'marrakech', 31.6295, -7.9811);
        $vehicle = $this->createVehicle($driver, 3);

        $departure = new \DateTimeImmutable('2026-12-10 10:00:00');
        $trip = $this->createMultiStopTrip($driver, $vehicle, [
            [$agadir, $departure, 0],
            [$marrakech, $departure->modify('+3 hours'), 120],
        ], 3);
        $stops = $trip->getStops()->getValues();

        /** @var BookingService $bookingService */
        $bookingService = static::getContainer()->get(BookingService::class);
        /** @var CancellationService $cancelService */
        $cancelService = static::getContainer()->get(CancellationService::class);
        /** @var SeatAvailabilityService $availService */
        $availService = static::getContainer()->get(SeatAvailabilityService::class);

        $bookTime = new \DateTimeImmutable('2026-12-08 08:00:00');
        $b1 = $bookingService->book($p1, (int) $trip->getId(), (int) $stops[0]->getId(), (int) $stops[1]->getId(), 1, $bookTime);
        $b2 = $bookingService->book($p2, (int) $trip->getId(), (int) $stops[0]->getId(), (int) $stops[1]->getId(), 1, $bookTime);
        $b3 = $bookingService->book($p3, (int) $trip->getId(), (int) $stops[0]->getId(), (int) $stops[1]->getId(), 1, $bookTime);

        self::assertSame(0, $availService->getAvailableSeats($trip, $stops[0], $stops[1]));

        // > 24h before departure => 100% refund & frees 1 seat
        $res1 = $cancelService->cancelByPassenger((int) $b1->getId(), $p1, 'Imprévu', new \DateTimeImmutable('2026-12-09 08:00:00'));
        self::assertSame(PaymentStatus::REFUNDED_FULL, $res1->getPaymentStatus());
        self::assertSame(120, $res1->getRefundAmountMad());
        self::assertSame(1, $availService->getAvailableSeats($trip, $stops[0], $stops[1]));

        // 10h before departure => 50% refund
        $res2 = $cancelService->cancelByPassenger((int) $b2->getId(), $p2, 'Retard', new \DateTimeImmutable('2026-12-10 00:00:00'));
        self::assertSame(PaymentStatus::REFUNDED_PARTIAL, $res2->getPaymentStatus());
        self::assertSame(60, $res2->getRefundAmountMad());

        // 1h before departure => 0% refund
        $res3 = $cancelService->cancelByPassenger((int) $b3->getId(), $p3, 'Dernière minute', new \DateTimeImmutable('2026-12-10 09:00:00'));
        self::assertSame(PaymentStatus::NO_REFUND, $res3->getPaymentStatus());
        self::assertSame(0, $res3->getRefundAmountMad());
        self::assertSame(3, $availService->getAvailableSeats($trip, $stops[0], $stops[1]));
    }

    public function testPassengerCannotCancelAfterDeparture(): void
    {
        $driver = $this->createUser('d2@test.ma', 'D', 'Two');
        $p1 = $this->createUser('p1b@test.ma', 'P1', 'Two');
        $agadir = $this->createCity('Agadir', 'agadir', 30.4278, -9.5981);
        $marrakech = $this->createCity('Marrakech', 'marrakech', 31.6295, -7.9811);
        $vehicle = $this->createVehicle($driver, 2);

        $departure = new \DateTimeImmutable('2026-12-10 10:00:00');
        $trip = $this->createMultiStopTrip($driver, $vehicle, [
            [$agadir, $departure, 0],
            [$marrakech, $departure->modify('+3 hours'), 120],
        ], 2);
        $stops = $trip->getStops()->getValues();

        $bookingService = static::getContainer()->get(BookingService::class);
        $cancelService = static::getContainer()->get(CancellationService::class);

        $b = $bookingService->book($p1, (int) $trip->getId(), (int) $stops[0]->getId(), (int) $stops[1]->getId(), 1, new \DateTimeImmutable('2026-12-08 08:00:00'));

        $this->expectException(CancellationNotAllowedException::class);
        $cancelService->cancelByPassenger((int) $b->getId(), $p1, 'Trop tard', new \DateTimeImmutable('2026-12-10 10:05:00'));
    }

    public function testDriverCancellationRefundsAllPassengersAndStopModificationLock(): void
    {
        $driver = $this->createUser('d3@test.ma', 'D', 'Three');
        $p1 = $this->createUser('p3c@test.ma', 'P', 'Three');
        $agadir = $this->createCity('Agadir', 'agadir', 30.4278, -9.5981);
        $marrakech = $this->createCity('Marrakech', 'marrakech', 31.6295, -7.9811);
        $vehicle = $this->createVehicle($driver, 3);

        $departure = new \DateTimeImmutable('+3 days 09:00');
        $trip = $this->createMultiStopTrip($driver, $vehicle, [
            [$agadir, $departure, 0],
            [$marrakech, $departure->modify('+3 hours'), 110],
        ], 3);
        $stops = $trip->getStops()->getValues();

        $bookingService = static::getContainer()->get(BookingService::class);
        $tripManagement = static::getContainer()->get(TripManagementService::class);
        $cancelService = static::getContainer()->get(CancellationService::class);

        $booking = $bookingService->book($p1, (int) $trip->getId(), (int) $stops[0]->getId(), (int) $stops[1]->getId(), 2);

        // Attempting >15 min schedule change while booked must fail
        try {
            $tripManagement->assertCanModifyStops($trip, [
                ['cityId' => (int) $agadir->getId(), 'meetingPoint' => 'A', 'departureAt' => $departure->modify('+45 minutes'), 'cumulativePriceMad' => 0],
                ['cityId' => (int) $marrakech->getId(), 'meetingPoint' => 'M', 'departureAt' => $departure->modify('+4 hours'), 'cumulativePriceMad' => 110],
            ]);
            self::fail('Expected TripModificationLockedException');
        } catch (TripModificationLockedException) {
            self::addToAssertionCount(1);
        }

        // Driver cancels the trip => 100% refund for passenger
        $cancelledTrip = $cancelService->cancelTripByDriver((int) $trip->getId(), $driver, 'Panne');
        $this->em->refresh($booking);
        $this->em->refresh($driver);

        self::assertSame(TripStatus::CANCELLED, $cancelledTrip->getStatus());
        self::assertSame(BookingStatus::CANCELLED_BY_DRIVER, $booking->getStatus());
        self::assertSame(PaymentStatus::REFUNDED_FULL, $booking->getPaymentStatus());
        self::assertSame(220, $booking->getRefundAmountMad());
        self::assertSame(1, $driver->getDriverCancellationsCount());
    }
}
