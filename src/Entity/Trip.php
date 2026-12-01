<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\TripStatus;
use App\Repository\TripRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: TripRepository::class)]
#[ORM\Index(name: 'idx_trip_status', columns: ['status'])]
class Trip
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'drivenTrips')]
    #[ORM\JoinColumn(nullable: false)]
    private ?User $driver = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private ?Vehicle $vehicle = null;

    #[ORM\Column(length: 20, enumType: TripStatus::class)]
    private TripStatus $status = TripStatus::PUBLISHED;

    #[ORM\Column]
    #[Assert\Range(min: 1, max: 7)]
    private int $totalSeats = 3;

    #[ORM\Column]
    private float $totalDistanceKm = 0.0;

    #[ORM\Column]
    private int $totalDurationMinutes = 0;

    #[ORM\Column]
    private int $suggestedTotalPriceMad = 0;

    /** @var array<string, mixed>|null */
    #[ORM\Column(nullable: true)]
    private ?array $routeGeometry = null;

    #[ORM\Column]
    private bool $instantBooking = true;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $notes = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $cancelledAt = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $cancellationReason = null;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    /** @var Collection<int, TripStop> */
    #[ORM\OneToMany(targetEntity: TripStop::class, mappedBy: 'trip', cascade: ['persist', 'remove'], orphanRemoval: true)]
    #[ORM\OrderBy(['stopOrder' => 'ASC'])]
    private Collection $stops;

    /** @var Collection<int, Booking> */
    #[ORM\OneToMany(targetEntity: Booking::class, mappedBy: 'trip')]
    #[ORM\OrderBy(['bookedAt' => 'DESC'])]
    private Collection $bookings;

    public function __construct()
    {
        $this->createdAt = new \DateTimeImmutable();
        $this->stops = new ArrayCollection();
        $this->bookings = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getDriver(): ?User
    {
        return $this->driver;
    }

    public function setDriver(?User $driver): static
    {
        $this->driver = $driver;

        return $this;
    }

    public function getVehicle(): ?Vehicle
    {
        return $this->vehicle;
    }

    public function setVehicle(?Vehicle $vehicle): static
    {
        $this->vehicle = $vehicle;

        return $this;
    }

    public function getStatus(): TripStatus
    {
        return $this->status;
    }

    public function setStatus(TripStatus $status): static
    {
        $this->status = $status;

        return $this;
    }

    public function getTotalSeats(): int
    {
        return $this->totalSeats;
    }

    public function setTotalSeats(int $totalSeats): static
    {
        $this->totalSeats = $totalSeats;

        return $this;
    }

    public function getTotalDistanceKm(): float
    {
        return $this->totalDistanceKm;
    }

    public function setTotalDistanceKm(float $totalDistanceKm): static
    {
        $this->totalDistanceKm = $totalDistanceKm;

        return $this;
    }

    public function getTotalDurationMinutes(): int
    {
        return $this->totalDurationMinutes;
    }

    public function setTotalDurationMinutes(int $totalDurationMinutes): static
    {
        $this->totalDurationMinutes = $totalDurationMinutes;

        return $this;
    }

    public function getSuggestedTotalPriceMad(): int
    {
        return $this->suggestedTotalPriceMad;
    }

    public function setSuggestedTotalPriceMad(int $suggestedTotalPriceMad): static
    {
        $this->suggestedTotalPriceMad = $suggestedTotalPriceMad;

        return $this;
    }

    /** @return array<string, mixed>|null */
    public function getRouteGeometry(): ?array
    {
        return $this->routeGeometry;
    }

    /** @param array<string, mixed>|null $routeGeometry */
    public function setRouteGeometry(?array $routeGeometry): static
    {
        $this->routeGeometry = $routeGeometry;

        return $this;
    }

    public function isInstantBooking(): bool
    {
        return $this->instantBooking;
    }

    public function setInstantBooking(bool $instantBooking): static
    {
        $this->instantBooking = $instantBooking;

        return $this;
    }

    public function getNotes(): ?string
    {
        return $this->notes;
    }

    public function setNotes(?string $notes): static
    {
        $this->notes = $notes;

        return $this;
    }

    public function getCancelledAt(): ?\DateTimeImmutable
    {
        return $this->cancelledAt;
    }

    public function setCancelledAt(?\DateTimeImmutable $cancelledAt): static
    {
        $this->cancelledAt = $cancelledAt;

        return $this;
    }

    public function getCancellationReason(): ?string
    {
        return $this->cancellationReason;
    }

    public function setCancellationReason(?string $cancellationReason): static
    {
        $this->cancellationReason = $cancellationReason;

        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function setCreatedAt(\DateTimeImmutable $createdAt): static
    {
        $this->createdAt = $createdAt;

        return $this;
    }

    /** @return Collection<int, TripStop> */
    public function getStops(): Collection
    {
        return $this->stops;
    }

    public function addStop(TripStop $stop): static
    {
        if (!$this->stops->contains($stop)) {
            $this->stops->add($stop);
            $stop->setTrip($this);
        }

        return $this;
    }

    public function removeStop(TripStop $stop): static
    {
        if ($this->stops->removeElement($stop)) {
            if ($stop->getTrip() === $this) {
                $stop->setTrip(null);
            }
        }

        return $this;
    }

    /** @return Collection<int, Booking> */
    public function getBookings(): Collection
    {
        return $this->bookings;
    }

    public function addBooking(Booking $booking): static
    {
        if (!$this->bookings->contains($booking)) {
            $this->bookings->add($booking);
            $booking->setTrip($this);
        }

        return $this;
    }

    public function getOriginStop(): ?TripStop
    {
        $origin = null;
        foreach ($this->stops as $stop) {
            if ($origin === null || $stop->getStopOrder() < $origin->getStopOrder()) {
                $origin = $stop;
            }
        }

        return $origin;
    }

    public function getDestinationStop(): ?TripStop
    {
        $destination = null;
        foreach ($this->stops as $stop) {
            if ($destination === null || $stop->getStopOrder() > $destination->getStopOrder()) {
                $destination = $stop;
            }
        }

        return $destination;
    }

    public function getStopByCity(City $city): ?TripStop
    {
        foreach ($this->stops as $stop) {
            if ($stop->getCity()?->getId() === $city->getId()) {
                return $stop;
            }
        }

        return null;
    }

    public function getRouteSummary(): string
    {
        $names = [];
        foreach ($this->stops as $stop) {
            if ($stop->getCity() !== null) {
                $names[] = $stop->getCity()->getName();
            }
        }

        return implode(' → ', $names);
    }

    /** @return list<Booking> */
    public function getActiveBookings(): array
    {
        $active = [];
        foreach ($this->bookings as $booking) {
            if ($booking->getStatus()->isActiveSeatsHolding()) {
                $active[] = $booking;
            }
        }

        return $active;
    }
}
