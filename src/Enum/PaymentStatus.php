<?php

declare(strict_types=1);

namespace App\Enum;

enum PaymentStatus: string
{
    case PAID_SIMULATED = 'paid_simulated';
    case REFUNDED_FULL = 'refunded_full';
    case REFUNDED_PARTIAL = 'refunded_partial';
    case NO_REFUND = 'no_refund';

    public function label(): string
    {
        return match ($this) {
            self::PAID_SIMULATED => 'Payé (simulé)',
            self::REFUNDED_FULL => 'Remboursé 100 %',
            self::REFUNDED_PARTIAL => 'Remboursé 50 %',
            self::NO_REFUND => 'Non remboursé',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::PAID_SIMULATED => 'bg-success',
            self::REFUNDED_FULL => 'bg-info text-dark',
            self::REFUNDED_PARTIAL => 'bg-warning text-dark',
            self::NO_REFUND => 'bg-secondary',
        };
    }
}
