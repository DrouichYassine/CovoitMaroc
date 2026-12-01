<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\BookingStatus;
use App\Enum\PaymentStatus;
use App\Repository\BookingRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: BookingRepository::class)]
#[ORM\Index(name: 'idx_booking_trip_status', columns: ['trip_id', 'status'])]
class Booking
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 32, unique: true)]
    private string $reference = '';

    #[ORM\ManyToOne(inversedBy: 'bookings')]
    #[ORM\JoinColumn(nullable: false)]
    private ?Trip $trip = null;

    #[ORM\ManyToOne(inversedBy: 'bookings')]
    #[ORM\JoinColumn(nullable: false)]
    private ?User $passenger = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private ?TripStop $departureStop = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private ?TripStop $arrivalStop = null;

    #[ORM\Column]
    #[Assert\Range(min: 1, max: 7)]
    private int $seatsBooked = 1;

    #[ORM\Column]
    private int $unitPriceMad = 0;

    #[ORM\Column]
    private int $totalPriceMad = 0;

    #[ORM\Column(length: 30, enumType: BookingStatus::class)]
    private BookingStatus $status = BookingStatus::CONFIRMED;

    #[ORM\Column(length: 30, enumType: PaymentStatus::class)]
    private PaymentStatus $paymentStatus = PaymentStatus::PAID_SIMULATED;

    #[ORM\Column]
    private int $refundAmountMad = 0;

    #[ORM\Column]
    private \DateTimeImmutable $bookedAt;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $cancelledAt = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $cancellationReason = null;

    /** @var Collection<int, Review> */
    #[ORM\OneToMany(targetEntity: Review::class, mappedBy: 'booking')]
    private Collection $reviews;

    public function __construct()
    {
        $this->bookedAt = new \DateTimeImmutable();
        $this->reviews = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getReference(): string
    {
        return $this->reference;
    }

    public function setReference(string $reference): static
    {
        $this->reference = $reference;

        return $this;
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

    public function getPassenger(): ?User
    {
        return $this->passenger;
    }

    public function setPassenger(?User $passenger): static
    {
        $this->passenger = $passenger;

        return $this;
    }

    public function getDepartureStop(): ?TripStop
    {
        return $this->departureStop;
    }

    public function setDepartureStop(?TripStop $departureStop): static
    {
        $this->departureStop = $departureStop;

        return $this;
    }

    public function getArrivalStop(): ?TripStop
    {
        return $this->arrivalStop;
    }

    public function setArrivalStop(?TripStop $arrivalStop): static
    {
        $this->arrivalStop = $arrivalStop;

        return $this;
    }

    public function getSeatsBooked(): int
    {
        return $this->seatsBooked;
    }

    public function setSeatsBooked(int $seatsBooked): static
    {
        $this->seatsBooked = $seatsBooked;

        return $this;
    }

    public function getUnitPriceMad(): int
    {
        return $this->unitPriceMad;
    }

    public function setUnitPriceMad(int $unitPriceMad): static
    {
        $this->unitPriceMad = $unitPriceMad;

        return $this;
    }

    public function getTotalPriceMad(): int
    {
        return $this->totalPriceMad;
    }

    public function setTotalPriceMad(int $totalPriceMad): static
    {
        $this->totalPriceMad = $totalPriceMad;

        return $this;
    }

    public function getStatus(): BookingStatus
    {
        return $this->status;
    }

    public function setStatus(BookingStatus $status): static
    {
        $this->status = $status;

        return $this;
    }

    public function getPaymentStatus(): PaymentStatus
    {
        return $this->paymentStatus;
    }

    public function setPaymentStatus(PaymentStatus $paymentStatus): static
    {
        $this->paymentStatus = $paymentStatus;

        return $this;
    }

    public function getRefundAmountMad(): int
    {
        return $this->refundAmountMad;
    }

    public function setRefundAmountMad(int $refundAmountMad): static
    {
        $this->refundAmountMad = $refundAmountMad;

        return $this;
    }

    public function getBookedAt(): \DateTimeImmutable
    {
        return $this->bookedAt;
    }

    public function setBookedAt(\DateTimeImmutable $bookedAt): static
    {
        $this->bookedAt = $bookedAt;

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

    /** @return Collection<int, Review> */
    public function getReviews(): Collection
    {
        return $this->reviews;
    }

    public function hasReviewBy(User $user): bool
    {
        foreach ($this->reviews as $review) {
            if ($review->getAuthor()?->getId() === $user->getId()) {
                return true;
            }
        }

        return false;
    }

    public function getSegmentLabel(): string
    {
        return sprintf(
            '%s → %s',
            $this->departureStop?->getCity()?->getName() ?? '?',
            $this->arrivalStop?->getCity()?->getName() ?? '?'
        );
    }
}
