<?php

declare(strict_types=1);

namespace App\Exception;

final class CannotBookOwnTripException extends CovoiturageDomainException
{
    public function __construct()
    {
        parent::__construct('Vous ne pouvez pas réserver une place sur votre propre trajet.');
    }
}
