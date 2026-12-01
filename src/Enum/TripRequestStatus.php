<?php

declare(strict_types=1);

namespace App\Enum;

enum TripRequestStatus: string
{
    case OPEN = 'open';
    case ACCEPTED = 'accepted';
    case CANCELLED = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::OPEN => 'En attente d\'un conducteur',
            self::ACCEPTED => 'Prise en charge',
            self::CANCELLED => 'Annulée',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::OPEN => 'bg-warning text-dark',
            self::ACCEPTED => 'bg-success',
            self::CANCELLED => 'bg-secondary',
        };
    }
}
