<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Booking;
use App\Entity\Trip;
use App\Entity\TripRequest;
use App\Entity\TripStop;
use App\Entity\User;
use App\Entity\Vehicle;
use App\Enum\BookingStatus;
use App\Enum\PaymentStatus;
use App\Enum\TripRequestStatus;
use App\Enum\TripStatus;
use App\Exception\CovoiturageDomainException;
use App\Service\Routing\OsrmClient;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;

final class TripRequestService
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly OsrmClient $osrmClient,
    ) {
    }

    /**
     * Allows a driver to accept an open passenger trip request, atomically creating
     * the Trip and a confirmed Booking for the requesting client.
     */
    public function acceptRequest(
        int $requestId,
        User $driver,
        Vehicle $vehicle,
        ?int $pricePerSeatMad = null,
        ?string $driverNotes = null,
        ?\DateTimeImmutable $now = null,
    ): Trip {
        $now ??= new \DateTimeImmutable();

        if ($vehicle->getOwner()?->getId() !== $driver->getId()) {
            throw new class('Ce véhicule ne vous appartient pas.') extends CovoiturageDomainException {};
        }

        return $this->entityManager->wrapInTransaction(function () use (
            $requestId,
            $driver,
            $vehicle,
            $pricePerSeatMad,
            $driverNotes,
            $now,
        ): Trip {
            $request = $this->entityManager->find(TripRequest::class, $requestId, LockMode::PESSIMISTIC_WRITE);
            if (!$request instanceof TripRequest) {
                throw new \InvalidArgumentException('Demande de trajet introuvable.');
            }

            if ($request->getStatus() !== TripRequestStatus::OPEN) {
                throw new class('Cette demande a déjà été prise en charge ou annulée.') extends CovoiturageDomainException {};
            }

            $passenger = $request->getPassenger();
            if ($passenger === null || $passenger->getId() === $driver->getId()) {
                throw new class('Vous ne pouvez pas prendre en charge votre propre demande.') extends CovoiturageDomainException {};
            }

            if ($vehicle->getTotalSeats() < $request->getSeatsRequested()) {
                throw new class(sprintf(
                    'Votre véhicule (%d places) n\'a pas assez de places pour cette demande (%d demandées).',
                    $vehicle->getTotalSeats(),
                    $request->getSeatsRequested()
                )) extends CovoiturageDomainException {};
            }

            $fromCity = $request->getDepartureCity();
            $toCity = $request->getArrivalCity();
            if ($fromCity === null || $toCity === null) {
                throw new \InvalidArgumentException('Villes de la demande invalides.');
            }

            $estimate = $this->osrmClient->estimateRoute([
                ['name' => $fromCity->getName(), 'latitude' => $fromCity->getLatitude(), 'longitude' => $fromCity->getLongitude()],
                ['name' => $toCity->getName(), 'latitude' => $toCity->getLatitude(), 'longitude' => $toCity->getLongitude()],
            ]);

            $suggestedPrice = (int) $estimate['suggestedTotalPriceMad'];
            $finalUnitPrice = $pricePerSeatMad !== null && $pricePerSeatMad > 0
                ? $pricePerSeatMad
                : ($request->getMaxPriceMad() !== null && $request->getMaxPriceMad() > 0 ? $request->getMaxPriceMad() : $suggestedPrice);

            $departureAt = $request->getDesiredDepartureAt();
            $durationMin = max(15, (int) $estimate['totalDurationMinutes']);
            $arrivalAt = $departureAt->modify(sprintf('+%d minutes', $durationMin));

            $trip = (new Trip())
                ->setDriver($driver)
                ->setVehicle($vehicle)
                ->setStatus(TripStatus::PUBLISHED)
                ->setTotalSeats($vehicle->getTotalSeats())
                ->setTotalDistanceKm((float) $estimate['totalDistanceKm'])
                ->setTotalDurationMinutes($durationMin)
                ->setSuggestedTotalPriceMad($suggestedPrice)
                ->setRouteGeometry($estimate['geometry'])
                ->setNotes($driverNotes !== null && trim($driverNotes) !== '' ? trim($driverNotes) : ('Trajet créé suite à la demande de ' . $passenger->getFirstName()));

            $stopOrigin = (new TripStop())
                ->setCity($fromCity)
                ->setStopOrder(0)
                ->setMeetingPoint($request->getDepartureMeetingPoint() ?: ('Centre-ville, ' . $fromCity->getName()))
                ->setDepartureAt($departureAt)
                ->setDistanceFromOriginKm(0.0)
                ->setDurationFromOriginMinutes(0)
                ->setCumulativePriceMad(0);

            $stopDest = (new TripStop())
                ->setCity($toCity)
                ->setStopOrder(1)
                ->setMeetingPoint($request->getArrivalMeetingPoint() ?: ('Centre-ville, ' . $toCity->getName()))
                ->setDepartureAt($arrivalAt)
                ->setDistanceFromOriginKm((float) $estimate['totalDistanceKm'])
                ->setDurationFromOriginMinutes($durationMin)
                ->setCumulativePriceMad($finalUnitPrice);

            $trip->addStop($stopOrigin)->addStop($stopDest);
            $this->entityManager->persist($trip);

            $booking = (new Booking())
                ->setReference(sprintf('COV-%s-%s', $now->format('Ymd'), strtoupper(bin2hex(random_bytes(3)))))
                ->setTrip($trip)
                ->setPassenger($passenger)
                ->setDepartureStop($stopOrigin)
                ->setArrivalStop($stopDest)
                ->setSeatsBooked($request->getSeatsRequested())
                ->setUnitPriceMad($finalUnitPrice)
                ->setTotalPriceMad($finalUnitPrice * $request->getSeatsRequested())
                ->setStatus(BookingStatus::CONFIRMED)
                ->setPaymentStatus(PaymentStatus::PAID_SIMULATED)
                ->setRefundAmountMad(0)
                ->setBookedAt($now);

            $trip->addBooking($booking);
            $this->entityManager->persist($booking);

            $request
                ->setStatus(TripRequestStatus::ACCEPTED)
                ->setAcceptedByDriver($driver)
                ->setCreatedTrip($trip)
                ->setAcceptedAt($now);

            $this->entityManager->flush();

            return $trip;
        });
    }

    public function cancelRequest(TripRequest $request, User $actor): TripRequest
    {
        if ($request->getPassenger()?->getId() !== $actor->getId()) {
            throw new class('Vous ne pouvez annuler que vos propres demandes.') extends CovoiturageDomainException {};
        }

        if ($request->getStatus() !== TripRequestStatus::OPEN) {
            throw new class('Seule une demande en attente peut être annulée.') extends CovoiturageDomainException {};
        }

        $request->setStatus(TripRequestStatus::CANCELLED);
        $this->entityManager->flush();

        return $request;
    }
}
