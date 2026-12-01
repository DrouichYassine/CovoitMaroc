<?php

declare(strict_types=1);

namespace App\Enum;

enum ReviewDirection: string
{
    case PASSENGER_TO_DRIVER = 'passenger_to_driver';
    case DRIVER_TO_PASSENGER = 'driver_to_passenger';

    public function label(): string
    {
        return match ($this) {
            self::PASSENGER_TO_DRIVER => 'Avis sur le conducteur',
            self::DRIVER_TO_PASSENGER => 'Avis sur le passager',
        };
    }
}
