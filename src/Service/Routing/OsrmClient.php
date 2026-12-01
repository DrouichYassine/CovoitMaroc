<?php

declare(strict_types=1);

namespace App\Service\Routing;

use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final class OsrmClient
{
    private const CACHE_TTL_SECONDS = 604800; // 7 days
    private const TORTUOSITY_FALLBACK_FACTOR = 1.25;
    private const FALLBACK_SPEED_KMH = 75.0;

    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly CacheInterface $cache,
        #[Autowire(service: 'limiter.osrm_api')]
        private readonly RateLimiterFactory $osrmLimiter,
        private readonly PricingSuggestionService $pricingSuggestionService,
        private readonly LoggerInterface $logger,
        #[Autowire('%app.osm_user_agent%')]
        private readonly string $userAgent,
        #[Autowire('%app.osrm_base_url%')]
        private readonly string $baseUrl,
    ) {
    }

    /**
     * Estimates route geometry, cumulative distances, durations, and suggested prices for ordered waypoints.
     *
     * @param list<array{name?: string, latitude: float, longitude: float}> $waypoints
     * @return array{
     *   totalDistanceKm: float,
     *   totalDurationMinutes: int,
     *   suggestedTotalPriceMad: int,
     *   isFallback: bool,
     *   geometry: array{type: string, coordinates: list<array{0: float, 1: float}>},
     *   stops: list<array{
     *     distanceFromOriginKm: float,
     *     durationFromOriginMinutes: int,
     *     cumulativePriceMad: int
     *   }>
     * }
     */
    public function estimateRoute(array $waypoints): array
    {
        if (count($waypoints) < 2) {
            throw new \InvalidArgumentException('Au moins 2 étapes sont nécessaires pour calculer un itinéraire.');
        }

        $coordSegments = array_map(
            static fn (array $wp): string => sprintf('%.6F,%.6F', (float) $wp['longitude'], (float) $wp['latitude']),
            $waypoints
        );
        $cacheKey = 'osrm_route_' . sha1(implode(';', $coordSegments));

        return $this->cache->get($cacheKey, function (ItemInterface $item) use ($waypoints, $coordSegments): array {
            $item->expiresAfter(self::CACHE_TTL_SECONDS);

            try {
                $this->osrmLimiter->create('osrm_global')->reserve(1, 2.0)->wait();

                $url = sprintf(
                    '%s/route/v1/driving/%s',
                    rtrim($this->baseUrl, '/'),
                    implode(';', $coordSegments)
                );

                $response = $this->httpClient->request('GET', $url, [
                    'query' => [
                        'overview' => 'full',
                        'geometries' => 'geojson',
                        'steps' => 'false',
                    ],
                    'headers' => [
                        'User-Agent' => $this->userAgent,
                        'Accept' => 'application/json',
                    ],
                    'timeout' => 6.0,
                ]);

                if ($response->getStatusCode() !== 200) {
                    throw new \RuntimeException('OSRM HTTP status ' . $response->getStatusCode());
                }

                $data = $response->toArray(false);
                if (($data['code'] ?? '') !== 'Ok' || empty($data['routes'][0])) {
                    throw new \RuntimeException('OSRM invalid route response');
                }

                $route = $data['routes'][0];
                $legs = $route['legs'] ?? [];
                if (count($legs) !== count($waypoints) - 1) {
                    throw new \RuntimeException('OSRM legs count mismatch');
                }

                $stops = [[
                    'distanceFromOriginKm' => 0.0,
                    'durationFromOriginMinutes' => 0,
                    'cumulativePriceMad' => 0,
                ]];

                $cumKm = 0.0;
                $cumMin = 0;
                foreach ($legs as $leg) {
                    $cumKm += ((float) ($leg['distance'] ?? 0.0)) / 1000.0;
                    $cumMin += (int) round(((float) ($leg['duration'] ?? 0.0)) / 60.0);
                    $stops[] = [
                        'distanceFromOriginKm' => round($cumKm, 1),
                        'durationFromOriginMinutes' => $cumMin,
                        'cumulativePriceMad' => $this->pricingSuggestionService->suggestPriceMad($cumKm),
                    ];
                }

                $geometry = $route['geometry'] ?? [
                    'type' => 'LineString',
                    'coordinates' => array_map(
                        static fn (array $wp): array => [(float) $wp['longitude'], (float) $wp['latitude']],
                        $waypoints
                    ),
                ];

                $lastStop = $stops[count($stops) - 1];

                return [
                    'totalDistanceKm' => $lastStop['distanceFromOriginKm'],
                    'totalDurationMinutes' => $lastStop['durationFromOriginMinutes'],
                    'suggestedTotalPriceMad' => $lastStop['cumulativePriceMad'],
                    'isFallback' => false,
                    'geometry' => $geometry,
                    'stops' => $stops,
                ];
            } catch (\Throwable $e) {
                $this->logger->warning('OSRM unavailable, using Haversine fallback: {message}', [
                    'message' => $e->getMessage(),
                ]);
                $item->expiresAfter(120);

                return $this->buildFallbackEstimate($waypoints);
            }
        });
    }

    /**
     * @param list<array{name?: string, latitude: float, longitude: float}> $waypoints
     * @return array<string, mixed>
     */
    private function buildFallbackEstimate(array $waypoints): array
    {
        $stops = [[
            'distanceFromOriginKm' => 0.0,
            'durationFromOriginMinutes' => 0,
            'cumulativePriceMad' => 0,
        ]];

        $cumKm = 0.0;
        $cumMin = 0;

        for ($i = 0, $max = count($waypoints) - 1; $i < $max; ++$i) {
            $straight = $this->pricingSuggestionService->computeHaversineDistanceKm(
                (float) $waypoints[$i]['latitude'],
                (float) $waypoints[$i]['longitude'],
                (float) $waypoints[$i + 1]['latitude'],
                (float) $waypoints[$i + 1]['longitude'],
            );
            $legKm = $straight * self::TORTUOSITY_FALLBACK_FACTOR;
            $legMin = (int) round(($legKm / self::FALLBACK_SPEED_KMH) * 60);

            $cumKm += $legKm;
            $cumMin += max(10, $legMin);

            $stops[] = [
                'distanceFromOriginKm' => round($cumKm, 1),
                'durationFromOriginMinutes' => $cumMin,
                'cumulativePriceMad' => $this->pricingSuggestionService->suggestPriceMad($cumKm),
            ];
        }

        $lastStop = $stops[count($stops) - 1];

        return [
            'totalDistanceKm' => $lastStop['distanceFromOriginKm'],
            'totalDurationMinutes' => $lastStop['durationFromOriginMinutes'],
            'suggestedTotalPriceMad' => $lastStop['cumulativePriceMad'],
            'isFallback' => true,
            'geometry' => [
                'type' => 'LineString',
                'coordinates' => array_map(
                    static fn (array $wp): array => [(float) $wp['longitude'], (float) $wp['latitude']],
                    $waypoints
                ),
            ],
            'stops' => $stops,
        ];
    }
}
