<?php

declare(strict_types=1);

namespace App\Tests\Functional;

final class WebControllersTest extends DatabaseTestCase
{
    public function testPublicAndProtectedRoutesAccessControl(): void
    {
        $admin = $this->createUser('admin@test.ma', 'Admin', 'User', ['ROLE_ADMIN']);
        $passenger = $this->createUser('user@test.ma', 'Normal', 'Passenger', ['ROLE_PASSENGER']);
        $driver = $this->createUser('driver1@test.ma', 'Driver', 'One', ['ROLE_DRIVER']);
        $agadir = $this->createCity('Agadir', 'agadir', 30.4278, -9.5981);
        $marrakech = $this->createCity('Marrakech', 'marrakech', 31.6295, -7.9811);
        $vehicle = $this->createVehicle($driver, 3);
        $trip = $this->createMultiStopTrip($driver, $vehicle, [
            [$agadir, new \DateTimeImmutable('+2 days 08:00'), 0],
            [$marrakech, new \DateTimeImmutable('+2 days 11:00'), 115],
        ]);

        $driver2 = $this->createUser('driver2@test.ma', 'Driver', 'Two', ['ROLE_DRIVER']);
        $vehicle2 = $this->createVehicle($driver2, 4);
        $essaouira = $this->createCity('Essaouira', 'essaouira', 31.5085, -9.7595);
        $casablanca = $this->createCity('Casablanca', 'casablanca', 33.5731, -7.5898);

        // Create multiple 4-stop trips (> 6 total TripStop rows) to ensure highlights query never truncates stops
        $this->createMultiStopTrip($driver2, $vehicle2, [
            [$agadir, new \DateTimeImmutable('+1 day 08:00'), 0],
            [$essaouira, new \DateTimeImmutable('+1 day 10:30'), 80],
            [$marrakech, new \DateTimeImmutable('+1 day 13:00'), 160],
            [$casablanca, new \DateTimeImmutable('+1 day 15:30'), 250],
        ]);
        $this->createMultiStopTrip($driver2, $vehicle2, [
            [$agadir, new \DateTimeImmutable('+3 days 08:00'), 0],
            [$essaouira, new \DateTimeImmutable('+3 days 10:30'), 80],
            [$marrakech, new \DateTimeImmutable('+3 days 13:00'), 160],
            [$casablanca, new \DateTimeImmutable('+3 days 15:30'), 250],
        ]);

        // Public routes
        foreach (['/', '/search', '/trips/' . $trip->getId(), '/login', '/register', '/users/' . $driver->getId()] as $path) {
            $this->client->request('GET', $path);
            self::assertResponseIsSuccessful('Public route failed: ' . $path);
        }

        // Protected routes redirect anonymous user
        foreach (['/bookings', '/requests', '/requests/new', '/driver/trips', '/driver/requests', '/driver/vehicles', '/admin'] as $path) {
            $this->client->request('GET', $path);
            self::assertResponseRedirects('/login');
        }

        // Passenger can access /bookings & /requests, but gets 403 on /driver/* & /admin
        $this->client->loginUser($passenger);
        $this->client->request('GET', '/');
        self::assertResponseIsSuccessful();
        self::assertStringNotContainsString('Publier un trajet', (string) $this->client->getResponse()->getContent());
        $this->client->request('GET', '/bookings');
        self::assertResponseIsSuccessful();
        $this->client->request('GET', '/requests');
        self::assertResponseIsSuccessful();
        $this->client->request('GET', '/requests/new');
        self::assertResponseIsSuccessful();
        $this->client->request('GET', '/driver/trips');
        self::assertResponseStatusCodeSame(403);
        $this->client->request('GET', '/driver/requests');
        self::assertResponseStatusCodeSame(403);
        $this->client->request('GET', '/admin');
        self::assertResponseStatusCodeSame(403);

        // Driver can access /driver/*, but gets 403 on passenger routes (/bookings, /requests) & /admin
        $this->client->loginUser($driver);
        $this->client->request('GET', '/');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Espace Conducteur', (string) $this->client->getResponse()->getContent());
        self::assertStringNotContainsString('Demander un trajet', (string) $this->client->getResponse()->getContent());
        $this->client->request('GET', '/driver/trips');
        self::assertResponseIsSuccessful();
        $this->client->request('GET', '/driver/requests');
        self::assertResponseIsSuccessful();
        $this->client->request('GET', '/bookings');
        self::assertResponseStatusCodeSame(403);
        $this->client->request('GET', '/requests');
        self::assertResponseStatusCodeSame(403);
        $this->client->request('GET', '/requests/new');
        self::assertResponseStatusCodeSame(403);
        $this->client->request('GET', '/admin');
        self::assertResponseStatusCodeSame(403);

        // Admin can access /admin & /admin/users, but gets 403 on /bookings, /requests & /driver/trips
        $this->client->loginUser($admin);
        $this->client->request('GET', '/admin');
        self::assertResponseIsSuccessful();
        $dashboardHtml = (string) $this->client->getResponse()->getContent();
        self::assertStringContainsString('conducteurs', $dashboardHtml);
        self::assertStringContainsString('passagers', $dashboardHtml);
        $this->client->request('GET', '/admin/users');
        self::assertResponseIsSuccessful();
        $usersHtml = (string) $this->client->getResponse()->getContent();
        self::assertStringContainsString('Conducteurs', $usersHtml);
        self::assertStringContainsString('Passagers / Clients', $usersHtml);
        $this->client->request('GET', '/bookings');
        self::assertResponseStatusCodeSame(403);
        $this->client->request('GET', '/requests');
        self::assertResponseStatusCodeSame(403);
        $this->client->request('GET', '/driver/trips');
        self::assertResponseStatusCodeSame(403);
    }

    public function testUserCanRegisterAndLogInEndToEnd(): void
    {
        $crawler = $this->client->request('GET', '/register');
        self::assertResponseIsSuccessful();

        $form = $crawler->selectButton('Créer mon compte')->form([
            'registration_form[accountType]' => 'passenger',
            'registration_form[firstName]' => 'Yassine',
            'registration_form[lastName]' => 'Test',
            'registration_form[email]' => 'yassine.e2e@test.ma',
            'registration_form[plainPassword][first]' => 'Secret123!',
            'registration_form[plainPassword][second]' => 'Secret123!',
        ]);
        $this->client->submit($form);
        self::assertResponseRedirects('/login');

        $loginCrawler = $this->client->followRedirect();
        self::assertResponseIsSuccessful();

        $loginForm = $loginCrawler->selectButton('Se connecter')->form([
            '_username' => 'yassine.e2e@test.ma',
            '_password' => 'Secret123!',
        ]);
        $this->client->submit($loginForm);
        self::assertResponseRedirects('/');

        $this->client->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Yassine', (string) $this->client->getResponse()->getContent());
    }

    public function testTripRequestFormValidationRules(): void
    {
        $passenger = $this->createUser('req.val@test.ma', 'Nadia', 'Val', ['ROLE_PASSENGER']);
        $c1 = $this->createCity('Agadir', 'agadir', 30.4278, -9.5981);
        $c2 = $this->createCity('Marrakech', 'marrakech', 31.6295, -7.9811);

        $this->client->loginUser($passenger);
        $crawler = $this->client->request('GET', '/requests/new');
        self::assertResponseIsSuccessful();

        // Same city + missing meeting points must fail validation (422)
        $badForm = $crawler->selectButton('Publier ma demande de trajet')->form([
            'trip_request[departureCity]' => (string) $c1->getId(),
            'trip_request[arrivalCity]' => (string) $c1->getId(),
            'trip_request[departureMeetingPoint]' => '',
            'trip_request[arrivalMeetingPoint]' => '',
            'trip_request[desiredDepartureAt]' => (new \DateTimeImmutable('+2 days 09:00'))->format('Y-m-d\TH:i'),
            'trip_request[seatsRequested]' => '1',
        ]);
        $this->client->submit($badForm);
        self::assertResponseStatusCodeSame(422);

        // Distinct cities + required meeting points, leaving optional maxPriceMad & notes blank => succeeds (302)
        $goodForm = $crawler->selectButton('Publier ma demande de trajet')->form([
            'trip_request[departureCity]' => (string) $c1->getId(),
            'trip_request[arrivalCity]' => (string) $c2->getId(),
            'trip_request[departureMeetingPoint]' => 'Place El Amal',
            'trip_request[arrivalMeetingPoint]' => 'Gare Guéliz',
            'trip_request[desiredDepartureAt]' => (new \DateTimeImmutable('+2 days 09:00'))->format('Y-m-d\TH:i'),
            'trip_request[seatsRequested]' => '2',
            'trip_request[maxPriceMad]' => '',
            'trip_request[notes]' => '',
        ]);
        $this->client->submit($goodForm);
        self::assertResponseRedirects('/requests');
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
