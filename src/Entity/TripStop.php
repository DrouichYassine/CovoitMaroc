<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\TripStopRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: TripStopRepository::class)]
#[ORM\UniqueConstraint(name: 'uniq_trip_stop_order', columns: ['trip_id', 'stop_order'])]
#[ORM\Index(name: 'idx_trip_stop_city_departure', columns: ['city_id', 'departure_at'])]
class TripStop
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'stops')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?Trip $trip = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private ?City $city = null;

    #[ORM\Column]
    #[Assert\GreaterThanOrEqual(0)]
    private int $stopOrder = 0;

    #[ORM\Column(length: 180)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 180)]
    private string $meetingPoint = '';

    #[ORM\Column]
    private \DateTimeImmutable $departureAt;

    #[ORM\Column]
    #[Assert\GreaterThanOrEqual(0)]
    private float $distanceFromOriginKm = 0.0;

    #[ORM\Column]
    #[Assert\GreaterThanOrEqual(0)]
    private int $durationFromOriginMinutes = 0;

    #[ORM\Column]
    #[Assert\GreaterThanOrEqual(0)]
    private int $cumulativePriceMad = 0;

    public function __construct()
    {
        $this->departureAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getTrip(): ?Trip
    {
        return $this->trip;
    }

    public function setTrip(?Trip $trip): static
    {
        $this->trip = $trip;

        return $this;
    }

    public function getCity(): ?City
    {
        return $this->city;
    }

    public function setCity(?City $city): static
    {
        $this->city = $city;

        return $this;
    }

    public function getStopOrder(): int
    {
        return $this->stopOrder;
    }

    public function setStopOrder(int $stopOrder): static
    {
        $this->stopOrder = $stopOrder;

        return $this;
    }

    public function getMeetingPoint(): string
    {
        return $this->meetingPoint;
    }

    public function setMeetingPoint(string $meetingPoint): static
    {
        $this->meetingPoint = trim($meetingPoint);

        return $this;
    }

    public function getDepartureAt(): \DateTimeImmutable
    {
        return $this->departureAt;
    }

    public function setDepartureAt(\DateTimeImmutable $departureAt): static
    {
        $this->departureAt = $departureAt;

        return $this;
    }

    public function getDistanceFromOriginKm(): float
    {
        return $this->distanceFromOriginKm;
    }

    public function setDistanceFromOriginKm(float $distanceFromOriginKm): static
    {
        $this->distanceFromOriginKm = $distanceFromOriginKm;

        return $this;
    }

    public function getDurationFromOriginMinutes(): int
    {
        return $this->durationFromOriginMinutes;
    }

    public function setDurationFromOriginMinutes(int $durationFromOriginMinutes): static
    {
        $this->durationFromOriginMinutes = $durationFromOriginMinutes;

        return $this;
    }

    public function getCumulativePriceMad(): int
    {
        return $this->cumulativePriceMad;
    }

    public function setCumulativePriceMad(int $cumulativePriceMad): static
    {
        $this->cumulativePriceMad = $cumulativePriceMad;

        return $this;
    }

    public function __toString(): string
    {
        return sprintf('%s (%s)', $this->city?->getName() ?? 'Étape', $this->departureAt->format('d/m H:i'));
    }
}
