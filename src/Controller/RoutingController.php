<?php

declare(strict_types=1);

namespace App\Controller;

use App\Repository\CityRepository;
use App\Service\Routing\NominatimClient;
use App\Service\Routing\OsrmClient;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api')]
final class RoutingController extends AbstractController
{
    #[Route('/cities/geocode', name: 'app_api_geocode', methods: ['GET'])]
    public function geocode(
        Request $request,
        CityRepository $cityRepository,
        NominatimClient $nominatimClient,
    ): JsonResponse {
        $query = trim((string) $request->query->get('q', ''));
        if (mb_strlen($query) < 2) {
            return $this->json(['results' => []]);
        }

        $localMatches = [];
        foreach ($cityRepository->findAllOrdered() as $city) {
            if (str_contains(mb_strtolower($city->getName()), mb_strtolower($query))) {
                $localMatches[] = [
                    'id' => $city->getId(),
                    'name' => $city->getName(),
                    'displayName' => sprintf('%s (%s)', $city->getName(), $city->getRegion()),
                    'latitude' => $city->getLatitude(),
                    'longitude' => $city->getLongitude(),
                    'source' => 'local',
                ];
            }
        }

        $remoteMatches = $nominatimClient->searchCity($query);

        return $this->json([
            'local' => $localMatches,
            'nominatim' => $remoteMatches,
        ]);
    }

    #[Route('/routing/estimate', name: 'app_api_route_estimate', methods: ['POST'])]
    public function estimate(
        Request $request,
        CityRepository $cityRepository,
        OsrmClient $osrmClient,
    ): JsonResponse {
        $payload = json_decode($request->getContent(), true);
        if (!is_array($payload) || empty($payload['cityIds']) || !is_array($payload['cityIds'])) {
            return $this->json(['error' => 'cityIds requis (au moins 2 villes).'], 400);
        }

        $waypoints = [];
        foreach ($payload['cityIds'] as $cityId) {
            $city = $cityRepository->find((int) $cityId);
            if ($city === null) {
                return $this->json(['error' => sprintf('Ville #%s introuvable.', (string) $cityId)], 404);
            }
            $waypoints[] = [
                'id' => $city->getId(),
                'name' => $city->getName(),
                'latitude' => $city->getLatitude(),
                'longitude' => $city->getLongitude(),
            ];
        }

        if (count($waypoints) < 2) {
            return $this->json(['error' => 'Sélectionnez au moins 2 villes.'], 400);
        }

        $estimate = $osrmClient->estimateRoute($waypoints);
        $estimate['waypoints'] = $waypoints;

        return $this->json($estimate);
    }
}
