<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\TripRequest;
use App\Enum\BookingStatus;
use App\Enum\TripRequestStatus;
use App\Exception\CovoiturageDomainException;
use App\Service\SeatAvailabilityService;
use App\Service\TripRequestService;

final class TripRequestFlowTest extends DatabaseTestCase
{
    public function testClientCreatesRequestAndDriverTakesItAtomically(): void
    {
        $clientUser = $this->createUser('client@test.ma', 'Nadia', 'Client', ['ROLE_PASSENGER']);
        $driver1 = $this->createUser('drv1@test.ma', 'Salma', 'Driver', ['ROLE_DRIVER']);
        $driver2 = $this->createUser('drv2@test.ma', 'Karim', 'Driver', ['ROLE_DRIVER']);

        $v1 = $this->createVehicle($driver1, 4);
        $v2 = $this->createVehicle($driver2, 4);

        $casa = $this->createCity('Casablanca', 'casablanca', 33.5731, -7.5898);
        $agadir = $this->createCity('Agadir', 'agadir', 30.4278, -9.5981);

        $request = (new TripRequest())
            ->setPassenger($clientUser)
            ->setDepartureCity($casa)
            ->setArrivalCity($agadir)
            ->setDepartureMeetingPoint('Gare Casa-Voyageurs')
            ->setDesiredDepartureAt(new \DateTimeImmutable('+3 days 08:00'))
            ->setSeatsRequested(2)
            ->setMaxPriceMad(210);
        $this->em->persist($request);
        $this->em->flush();

        /** @var TripRequestService $requestService */
        $requestService = static::getContainer()->get(TripRequestService::class);
        /** @var SeatAvailabilityService $availabilityService */
        $availabilityService = static::getContainer()->get(SeatAvailabilityService::class);

        $trip = $requestService->acceptRequest((int) $request->getId(), $driver1, $v1, 200, 'Départ confirmé');

        $this->em->refresh($request);
        self::assertSame(TripRequestStatus::ACCEPTED, $request->getStatus());
        self::assertSame($driver1->getId(), $request->getAcceptedByDriver()?->getId());
        self::assertSame($trip->getId(), $request->getCreatedTrip()?->getId());

        $bookings = $trip->getBookings();
        self::assertCount(1, $bookings);
        $booking = $bookings->first();
        self::assertSame(BookingStatus::CONFIRMED, $booking->getStatus());
        self::assertSame(2, $booking->getSeatsBooked());
        self::assertSame(400, $booking->getTotalPriceMad());

        // Remaining 2 seats on the 4-seat vehicle stay available to other passengers
        $stops = $trip->getStops()->getValues();
        self::assertSame(2, $availabilityService->getAvailableSeats($trip, $stops[0], $stops[1]));

        // A second driver cannot accept an already-accepted request
        $this->expectException(CovoiturageDomainException::class);
        $requestService->acceptRequest((int) $request->getId(), $driver2, $v2);
    }
}
