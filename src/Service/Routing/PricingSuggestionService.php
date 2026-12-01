<?php

declare(strict_types=1);

namespace App\Service\Routing;

final class PricingSuggestionService
{
    public const PRICE_PER_KM_MAD = 0.45;
    public const MIN_PRICE_MAD = 20;
    public const ROUND_STEP_MAD = 5;

    public function suggestPriceMad(float $distanceKm): int
    {
        if ($distanceKm <= 0.0) {
            return 0;
        }

        $raw = $distanceKm * self::PRICE_PER_KM_MAD;
        $rounded = (int) (round($raw / self::ROUND_STEP_MAD) * self::ROUND_STEP_MAD);

        return max(self::MIN_PRICE_MAD, $rounded);
    }

    public function computeHaversineDistanceKm(float $lat1, float $lon1, float $lat2, float $lon2): float
    {
        $earthRadiusKm = 6371.0;
        $dLat = deg2rad($lat2 - $lat1);
        $dLon = deg2rad($lon2 - $lon1);

        $a = sin($dLat / 2) ** 2
            + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * (sin($dLon / 2) ** 2);

        $c = 2 * atan2(sqrt($a), sqrt(1 - $a));

        return $earthRadiusKm * $c;
    }
}
