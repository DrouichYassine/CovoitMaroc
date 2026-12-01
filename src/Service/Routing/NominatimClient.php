<?php

declare(strict_types=1);

namespace App\Service\Routing;

use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final class NominatimClient
{
    private const CACHE_TTL_SECONDS = 2592000; // 30 days per Nominatim caching guideline

    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly CacheInterface $cache,
        #[Autowire(service: 'limiter.nominatim_api')]
        private readonly RateLimiterFactory $nominatimLimiter,
        private readonly LoggerInterface $logger,
        #[Autowire('%app.osm_user_agent%')]
        private readonly string $userAgent,
        #[Autowire('%app.nominatim_base_url%')]
        private readonly string $baseUrl,
    ) {
    }

    /**
     * Searches Moroccan locations via OpenStreetMap Nominatim while respecting
     * the 1 req/sec rate limit, mandatory User-Agent, and long-term caching.
     *
     * @return list<array{name: string, displayName: string, latitude: float, longitude: float}>
     */
    public function searchCity(string $query): array
    {
        $normalized = mb_strtolower(trim($query));
        if (mb_strlen($normalized) < 2) {
            return [];
        }

        $cacheKey = 'nominatim_ma_' . sha1($normalized);

        return $this->cache->get($cacheKey, function (ItemInterface $item) use ($normalized): array {
            $item->expiresAfter(self::CACHE_TTL_SECONDS);

            try {
                // Respect Nominatim policy: max 1 request per second
                $this->nominatimLimiter->create('nominatim_global')->reserve(1, 3.0)->wait();

                $response = $this->httpClient->request('GET', rtrim($this->baseUrl, '/') . '/search', [
                    'query' => [
                        'q' => $normalized,
                        'countrycodes' => 'ma',
                        'format' => 'jsonv2',
                        'limit' => 5,
                        'addressdetails' => 1,
                    ],
                    'headers' => [
                        'User-Agent' => $this->userAgent,
                        'Accept' => 'application/json',
                        'Accept-Language' => 'fr',
                    ],
                    'timeout' => 5.0,
                ]);

                if ($response->getStatusCode() !== 200) {
                    $item->expiresAfter(60);

                    return [];
                }

                $payload = $response->toArray(false);
                $results = [];
                foreach ($payload as $entry) {
                    if (!isset($entry['lat'], $entry['lon'], $entry['display_name'])) {
                        continue;
                    }
                    $results[] = [
                        'name' => (string) ($entry['name'] ?? explode(',', (string) $entry['display_name'])[0]),
                        'displayName' => (string) $entry['display_name'],
                        'latitude' => (float) $entry['lat'],
                        'longitude' => (float) $entry['lon'],
                    ];
                }

                return $results;
            } catch (\Throwable $e) {
                $this->logger->warning('Nominatim lookup failed: {message}', ['message' => $e->getMessage()]);
                $item->expiresAfter(30);

                return [];
            }
        });
    }
}
