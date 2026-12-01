<?php

declare(strict_types=1);

namespace App\Enum;

enum BookingStatus: string
{
    case CONFIRMED = 'confirmed';
    case CANCELLED_BY_PASSENGER = 'cancelled_by_passenger';
    case CANCELLED_BY_DRIVER = 'cancelled_by_driver';
    case COMPLETED = 'completed';

    public function isActiveSeatsHolding(): bool
    {
        return $this === self::CONFIRMED || $this === self::COMPLETED;
    }

    public function label(): string
    {
        return match ($this) {
            self::CONFIRMED => 'Confirmée',
            self::CANCELLED_BY_PASSENGER => 'Annulée par le passager',
            self::CANCELLED_BY_DRIVER => 'Annulée par le conducteur',
            self::COMPLETED => 'Effectuée',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::CONFIRMED => 'bg-success',
            self::CANCELLED_BY_PASSENGER => 'bg-warning text-dark',
            self::CANCELLED_BY_DRIVER => 'bg-danger',
            self::COMPLETED => 'bg-secondary',
        };
    }
}
