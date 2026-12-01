<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Service\Routing\NominatimClient;
use App\Service\Routing\OsrmClient;
use App\Service\Routing\PricingSuggestionService;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\RateLimiter\Storage\InMemoryStorage;

final class RoutingClientsTest extends TestCase
{
    public function testNominatimSendsUserAgentAndCachesResults(): void
    {
        $calls = 0;
        $capturedUrl = '';
        $capturedUserAgent = '';
        $httpClient = new MockHttpClient(function (string $method, string $url, array $options) use (&$calls, &$capturedUrl, &$capturedUserAgent): MockResponse {
            ++$calls;
            $capturedUrl = $url;
            $capturedUserAgent = (string) ($options['normalized_headers']['user-agent'][0] ?? '');

            return new MockResponse(json_encode([
                [
                    'name' => 'Chefchaouen',
                    'display_name' => 'Chefchaouen, Tanger-Tétouan-Al Hoceïma, Maroc',
                    'lat' => '35.1688',
                    'lon' => '-5.2636',
                ],
            ], JSON_THROW_ON_ERROR), ['http_code' => 200]);
        });

        $limiter = new RateLimiterFactory([
            'id' => 'nominatim_test',
            'policy' => 'fixed_window',
            'limit' => 10,
            'interval' => '1 second',
        ], new InMemoryStorage());

        $client = new NominatimClient(
            $httpClient,
            new ArrayAdapter(),
            $limiter,
            new NullLogger(),
            'CovoiturageMarocPFE/1.0 (test@example.ma)',
            'https://nominatim.openstreetmap.org'
        );

        $first = $client->searchCity('Chefchaouen');
        $second = $client->searchCity('Chefchaouen');

        self::assertStringContainsString('countrycodes=ma', $capturedUrl);
        self::assertStringContainsString('CovoiturageMarocPFE/1.0 (test@example.ma)', $capturedUserAgent);
        self::assertCount(1, $first);
        self::assertSame('Chefchaouen', $first[0]['name']);
        self::assertEqualsWithDelta(35.1688, $first[0]['latitude'], 0.0001);
        self::assertSame($first, $second);
        self::assertSame(1, $calls, 'Second call must hit cache without calling HTTP');
    }

    public function testOsrmParsesLegsAndFallsBackOnError(): void
    {
        $okResponse = new MockResponse(json_encode([
            'code' => 'Ok',
            'routes' => [[
                'legs' => [
                    ['distance' => 175000, 'duration' => 9900],
                    ['distance' => 177000, 'duration' => 9000],
                ],
                'geometry' => [
                    'type' => 'LineString',
                    'coordinates' => [[-9.5981, 30.4278], [-9.7595, 31.5085], [-7.9811, 31.6295]],
                ],
            ]],
        ], JSON_THROW_ON_ERROR), ['http_code' => 200]);

        $limiter = new RateLimiterFactory([
            'id' => 'osrm_test',
            'policy' => 'sliding_window',
            'limit' => 10,
            'interval' => '10 seconds',
        ], new InMemoryStorage());

        $waypoints = [
            ['name' => 'Agadir', 'latitude' => 30.4278, 'longitude' => -9.5981],
            ['name' => 'Essaouira', 'latitude' => 31.5085, 'longitude' => -9.7595],
            ['name' => 'Marrakech', 'latitude' => 31.6295, 'longitude' => -7.9811],
        ];

        $osrmOk = new OsrmClient(
            new MockHttpClient([$okResponse]),
            new ArrayAdapter(),
            $limiter,
            new PricingSuggestionService(),
            new NullLogger(),
            'CovoiturageMarocPFE/1.0 (test@example.ma)',
            'https://router.project-osrm.org'
        );

        $estimate = $osrmOk->estimateRoute($waypoints);
        self::assertFalse($estimate['isFallback']);
        self::assertEqualsWithDelta(352.0, $estimate['totalDistanceKm'], 0.1);
        self::assertSame(315, $estimate['totalDurationMinutes']);
        self::assertSame(0, $estimate['stops'][0]['cumulativePriceMad']);
        self::assertSame(80, $estimate['stops'][1]['cumulativePriceMad']);
        self::assertSame(160, $estimate['stops'][2]['cumulativePriceMad']);

        // Now test fallback when OSRM is unavailable
        $osrmFail = new OsrmClient(
            new MockHttpClient([new MockResponse('', ['http_code' => 503])]),
            new ArrayAdapter(),
            $limiter,
            new PricingSuggestionService(),
            new NullLogger(),
            'CovoiturageMarocPFE/1.0 (test@example.ma)',
            'https://router.project-osrm.org'
        );

        $fallback = $osrmFail->estimateRoute($waypoints);
        self::assertTrue($fallback['isFallback']);
        self::assertGreaterThan(250.0, $fallback['totalDistanceKm']);
        self::assertGreaterThan(0, $fallback['suggestedTotalPriceMad']);
    }
}
