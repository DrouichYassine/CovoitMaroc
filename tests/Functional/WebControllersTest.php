<?php

declare(strict_types=1);

namespace App\Tests\Functional;

final class WebControllersTest extends DatabaseTestCase
{
    public function testPublicAndProtectedRoutesAccessControl(): void
    {
        $admin = $this->createUser('admin@test.ma', 'Admin', 'User', ['ROLE_ADMIN']);
        $user = $this->createUser('user@test.ma', 'Normal', 'User', ['ROLE_USER']);
        $agadir = $this->createCity('Agadir', 'agadir', 30.4278, -9.5981);
        $marrakech = $this->createCity('Marrakech', 'marrakech', 31.6295, -7.9811);
        $vehicle = $this->createVehicle($user, 3);
        $trip = $this->createMultiStopTrip($user, $vehicle, [
            [$agadir, new \DateTimeImmutable('+2 days 08:00'), 0],
            [$marrakech, new \DateTimeImmutable('+2 days 11:00'), 115],
        ]);

        // Public routes
        foreach (['/', '/search', '/trips/' . $trip->getId(), '/login', '/register', '/users/' . $user->getId()] as $path) {
            $this->client->request('GET', $path);
            self::assertResponseIsSuccessful('Public route failed: ' . $path);
        }

        // Protected routes redirect anonymous user
        foreach (['/bookings', '/driver/trips', '/driver/vehicles', '/admin'] as $path) {
            $this->client->request('GET', $path);
            self::assertResponseRedirects('/login');
        }

        // Normal user can access /bookings & /driver/trips but gets 403 on /admin
        $this->client->loginUser($user);
        $this->client->request('GET', '/bookings');
        self::assertResponseIsSuccessful();
        $this->client->request('GET', '/driver/trips');
        self::assertResponseIsSuccessful();
        $this->client->request('GET', '/admin');
        self::assertResponseStatusCodeSame(403);

        // Admin can access /admin
        $this->client->loginUser($admin);
        $this->client->request('GET', '/admin');
        self::assertResponseIsSuccessful();
    }

    public function testApiRoutingEstimateReturnsJson(): void
    {
        $c1 = $this->createCity('Agadir', 'agadir', 30.4278, -9.5981);
        $c2 = $this->createCity('Marrakech', 'marrakech', 31.6295, -7.9811);

        $this->client->request(
            'POST',
            '/api/routing/estimate',
            server: ['CONTENT_TYPE' => 'application/json'],
            content: json_encode(['cityIds' => [$c1->getId(), $c2->getId()]], JSON_THROW_ON_ERROR)
        );

        self::assertResponseIsSuccessful();
        $data = json_decode((string) $this->client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertArrayHasKey('totalDistanceKm', $data);
        self::assertArrayHasKey('suggestedTotalPriceMad', $data);
        self::assertCount(2, $data['stops']);
    }
}
