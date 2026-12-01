<?php

declare(strict_types=1);

namespace App\Enum;

enum TripStatus: string
{
    case PUBLISHED = 'published';
    case IN_PROGRESS = 'in_progress';
    case COMPLETED = 'completed';
    case CANCELLED = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::PUBLISHED => 'Publié',
            self::IN_PROGRESS => 'En cours',
            self::COMPLETED => 'Terminé',
            self::CANCELLED => 'Annulé',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::PUBLISHED => 'bg-success',
            self::IN_PROGRESS => 'bg-primary',
            self::COMPLETED => 'bg-secondary',
            self::CANCELLED => 'bg-danger',
        };
    }
}
