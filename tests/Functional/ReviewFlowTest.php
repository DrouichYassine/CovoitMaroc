<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Enum\ReviewDirection;
use App\Exception\ReviewNotAllowedException;
use App\Service\BookingService;
use App\Service\ReviewService;
use App\Service\TripManagementService;

final class ReviewFlowTest extends DatabaseTestCase
{
    public function testMutualReviewsOnlyAllowedAfterTripCompletion(): void
    {
        $driver = $this->createUser('drv@test.ma', 'Salma', 'Driver');
        $passenger = $this->createUser('pax@test.ma', 'Omar', 'Passenger');
        $outsider = $this->createUser('out@test.ma', 'Other', 'User');

        $agadir = $this->createCity('Agadir', 'agadir', 30.4278, -9.5981);
        $marrakech = $this->createCity('Marrakech', 'marrakech', 31.6295, -7.9811);
        $vehicle = $this->createVehicle($driver, 3);

        $departure = new \DateTimeImmutable('+2 days 08:00');
        $trip = $this->createMultiStopTrip($driver, $vehicle, [
            [$agadir, $departure, 0],
            [$marrakech, $departure->modify('+3 hours'), 115],
        ], 3);
        $stops = $trip->getStops()->getValues();

        /** @var BookingService $bookingService */
        $bookingService = static::getContainer()->get(BookingService::class);
        /** @var TripManagementService $tripManagement */
        $tripManagement = static::getContainer()->get(TripManagementService::class);
        /** @var ReviewService $reviewService */
        $reviewService = static::getContainer()->get(ReviewService::class);

        $booking = $bookingService->book($passenger, (int) $trip->getId(), (int) $stops[0]->getId(), (int) $stops[1]->getId(), 1);

        // Before trip is completed => rejected
        try {
            $reviewService->submitReview($booking, $passenger, 5, 'Trop tôt');
            self::fail('Review before completion should be rejected.');
        } catch (ReviewNotAllowedException) {
            self::addToAssertionCount(1);
        }

        // Complete trip
        $tripManagement->completeTrip($trip, $driver);

        // Outsider cannot review
        try {
            $reviewService->submitReview($booking, $outsider, 1, 'Intrus');
            self::fail('Outsider review should be rejected.');
        } catch (ReviewNotAllowedException) {
            self::addToAssertionCount(1);
        }

        // Passenger reviews Driver
        $r1 = $reviewService->submitReview($booking, $passenger, 5, 'Parfait !');
        self::assertSame(ReviewDirection::PASSENGER_TO_DRIVER, $r1->getDirection());

        // Driver reviews Passenger
        $r2 = $reviewService->submitReview($booking, $driver, 4, 'Très ponctuel.');
        self::assertSame(ReviewDirection::DRIVER_TO_PASSENGER, $r2->getDirection());

        $this->em->refresh($driver);
        $this->em->refresh($passenger);
        self::assertSame('5.00', $driver->getAverageRating());
        self::assertSame(1, $driver->getRatingsCount());
        self::assertSame('4.00', $passenger->getAverageRating());

        // Duplicate review in same direction => rejected
        $this->expectException(ReviewNotAllowedException::class);
        $reviewService->submitReview($booking, $passenger, 3, 'Doublon');
    }
}
