<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\TripRequestStatus;
use App\Repository\TripRequestRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: TripRequestRepository::class)]
#[ORM\Index(name: 'idx_trip_request_status_date', columns: ['status', 'desired_departure_at'])]
class TripRequest
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?User $passenger = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private ?City $departureCity = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private ?City $arrivalCity = null;

    #[ORM\Column(length: 180, nullable: true)]
    #[Assert\Length(max: 180)]
    private ?string $departureMeetingPoint = null;

    #[ORM\Column(length: 180, nullable: true)]
    #[Assert\Length(max: 180)]
    private ?string $arrivalMeetingPoint = null;

    #[ORM\Column]
    private \DateTimeImmutable $desiredDepartureAt;

    #[ORM\Column]
    #[Assert\Range(min: 1, max: 7)]
    private int $seatsRequested = 1;

    #[ORM\Column(nullable: true)]
    #[Assert\PositiveOrZero]
    private ?int $maxPriceMad = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    #[Assert\Length(max: 1000)]
    private ?string $notes = null;

    #[ORM\Column(length: 20, enumType: TripRequestStatus::class)]
    private TripRequestStatus $status = TripRequestStatus::OPEN;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true)]
    private ?User $acceptedByDriver = null;

    #[ORM\OneToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Trip $createdTrip = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $acceptedAt = null;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    public function __construct()
    {
        $this->createdAt = new \DateTimeImmutable();
        $this->desiredDepartureAt = (new \DateTimeImmutable('+1 day'))->setTime(9, 0);
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getPassenger(): ?User
    {
        return $this->passenger;
    }

    public function setPassenger(?User $passenger): static
    {
        $this->passenger = $passenger;

        return $this;
    }

    public function getDepartureCity(): ?City
    {
        return $this->departureCity;
    }

    public function setDepartureCity(?City $departureCity): static
    {
        $this->departureCity = $departureCity;

        return $this;
    }

    public function getArrivalCity(): ?City
    {
        return $this->arrivalCity;
    }

    public function setArrivalCity(?City $arrivalCity): static
    {
        $this->arrivalCity = $arrivalCity;

        return $this;
    }

    public function getDepartureMeetingPoint(): ?string
    {
        return $this->departureMeetingPoint;
    }

    public function setDepartureMeetingPoint(?string $departureMeetingPoint): static
    {
        $this->departureMeetingPoint = $departureMeetingPoint !== null ? trim($departureMeetingPoint) : null;

        return $this;
    }

    public function getArrivalMeetingPoint(): ?string
    {
        return $this->arrivalMeetingPoint;
    }

    public function setArrivalMeetingPoint(?string $arrivalMeetingPoint): static
    {
        $this->arrivalMeetingPoint = $arrivalMeetingPoint !== null ? trim($arrivalMeetingPoint) : null;

        return $this;
    }

    public function getDesiredDepartureAt(): \DateTimeImmutable
    {
        return $this->desiredDepartureAt;
    }

    public function setDesiredDepartureAt(\DateTimeImmutable $desiredDepartureAt): static
    {
        $this->desiredDepartureAt = $desiredDepartureAt;

        return $this;
    }

    public function getSeatsRequested(): int
    {
        return $this->seatsRequested;
    }

    public function setSeatsRequested(int $seatsRequested): static
    {
        $this->seatsRequested = $seatsRequested;

        return $this;
    }

    public function getMaxPriceMad(): ?int
    {
        return $this->maxPriceMad;
    }

    public function setMaxPriceMad(?int $maxPriceMad): static
    {
        $this->maxPriceMad = $maxPriceMad;

        return $this;
    }

    public function getNotes(): ?string
    {
        return $this->notes;
    }

    public function setNotes(?string $notes): static
    {
        $this->notes = $notes !== null ? trim($notes) : null;

        return $this;
    }

    public function getStatus(): TripRequestStatus
    {
        return $this->status;
    }

    public function setStatus(TripRequestStatus $status): static
    {
        $this->status = $status;

        return $this;
    }

    public function getAcceptedByDriver(): ?User
    {
        return $this->acceptedByDriver;
    }

    public function setAcceptedByDriver(?User $acceptedByDriver): static
    {
        $this->acceptedByDriver = $acceptedByDriver;

        return $this;
    }

    public function getCreatedTrip(): ?Trip
    {
        return $this->createdTrip;
    }

    public function setCreatedTrip(?Trip $createdTrip): static
    {
        $this->createdTrip = $createdTrip;

        return $this;
    }

    public function getAcceptedAt(): ?\DateTimeImmutable
    {
        return $this->acceptedAt;
    }

    public function setAcceptedAt(?\DateTimeImmutable $acceptedAt): static
    {
        $this->acceptedAt = $acceptedAt;

        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getRouteLabel(): string
    {
        return sprintf(
            '%s → %s',
            $this->departureCity?->getName() ?? '?',
            $this->arrivalCity?->getName() ?? '?'
        );
    }
}
