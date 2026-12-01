<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Service\Routing\PricingSuggestionService;
use PHPUnit\Framework\TestCase;

final class PricingSuggestionServiceTest extends TestCase
{
    public function testSuggestPriceMad(): void
    {
        $service = new PricingSuggestionService();

        self::assertSame(0, $service->suggestPriceMad(0.0));
        self::assertSame(20, $service->suggestPriceMad(15.0)); // Min fare 20 MAD
        self::assertSame(80, $service->suggestPriceMad(175.0)); // Agadir -> Essaouira
        self::assertSame(115, $service->suggestPriceMad(250.0)); // Agadir -> Marrakech
        self::assertSame(110, $service->suggestPriceMad(240.0)); // Marrakech -> Casablanca
    }

    public function testComputeHaversineDistanceKm(): void
    {
        $service = new PricingSuggestionService();
        // Agadir (30.4278, -9.5981) to Marrakech (31.6295, -7.9811) is ~204 km straight line
        $km = $service->computeHaversineDistanceKm(30.4278, -9.5981, 31.6295, -7.9811);

        self::assertGreaterThan(190.0, $km);
        self::assertLessThan(220.0, $km);
    }
}
