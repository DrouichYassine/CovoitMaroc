<?php

declare(strict_types=1);

namespace App\Exception;

final class InsufficientSeatsException extends CovoiturageDomainException
{
    public function __construct(int $requested, int $available)
    {
        parent::__construct(sprintf(
            'Places insuffisantes sur ce tronçon : %d demandée(s), %d disponible(s).',
            $requested,
            $available
        ));
    }
}
