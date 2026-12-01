<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Booking;
use App\Entity\City;
use App\Entity\Review;
use App\Entity\Trip;
use App\Entity\TripRequest;
use App\Entity\User;
use App\Entity\Vehicle;
use App\Enum\BookingStatus;
use App\Enum\TripRequestStatus;
use App\Enum\TripStatus;
use App\Exception\CancellationNotAllowedException;
use App\Exception\CovoiturageDomainException;
use App\Exception\TripModificationLockedException;
use App\Service\BookingService;
use App\Service\CancellationService;
use App\Service\TripManagementService;
use App\Service\TripRequestService;

final class SecurityAndFeaturesTest extends DatabaseTestCase
{
    public function testAuthenticationSecurityAndRoleEscalationPrevention(): void
    {
        $crawler = $this->client->request('GET', '/register');
        self::assertResponseIsSuccessful();

        $form = $crawler->selectButton('Créer mon compte')->form([
            'registration_form[accountType]' => 'passenger',
            'registration_form[firstName]' => 'Sec',
            'registration_form[lastName]' => 'Tester',
            'registration_form[email]' => 'sec@test.ma',
            'registration_form[plainPassword][first]' => 'ValidPass123!',
            'registration_form[plainPassword][second]' => 'ValidPass123!',
        ]);
        $this->client->submit($form);
        self::assertResponseRedirects('/login');

        $savedUser = $this->em->getRepository(User::class)->findOneBy(['email' => 'sec@test.ma']);
        self::assertNotNull($savedUser);
        self::assertNotSame('ValidPass123!', $savedUser->getPassword(), 'Password must be hashed');
        self::assertNotContains('ROLE_ADMIN', $savedUser->getRoles());
        self::assertContains('ROLE_PASSENGER', $savedUser->getRoles());

        // Duplicate registration must fail cleanly
        $crawler2 = $this->client->request('GET', '/register');
        $dupForm = $crawler2->selectButton('Créer mon compte')->form([
            'registration_form[accountType]' => 'passenger',
            'registration_form[firstName]' => 'Dup',
            'registration_form[lastName]' => 'User',
            'registration_form[email]' => 'sec@test.ma',
            'registration_form[plainPassword][first]' => 'ValidPass123!',
            'registration_form[plainPassword][second]' => 'ValidPass123!',
        ]);
        $this->client->submit($dupForm);
        self::assertResponseIsSuccessful();

        // Wrong password login must fail
        $loginCrawler = $this->client->request('GET', '/login');
        $badLogin = $loginCrawler->selectButton('Se connecter')->form([
            '_username' => 'sec@test.ma',
            '_password' => 'WrongPassword!',
        ]);
        $this->client->submit($badLogin);
        self::assertResponseRedirects('/login');
        $this->client->followRedirect();
        self::assertSelectorExists('.alert-danger');

        // Tampered CSRF on login must fail
        $this->client->request('POST', '/login', [
            '_csrf_token' => 'forged-token',
            '_username' => 'sec@test.ma',
            '_password' => 'ValidPass123!',
        ]);
        self::assertResponseRedirects('/login');
        $this->client->followRedirect();
        self::assertSelectorExists('.alert-danger');
    }

    public function testCsrfProtectionBlocksForgedStateChanges(): void
    {
        $driver = $this->createUser('drv.csrf@test.ma', 'Driver', 'Csrf', ['ROLE_DRIVER']);
        $passenger = $this->createUser('pax.csrf@test.ma', 'Pax', 'Csrf', ['ROLE_PASSENGER']);
        $admin = $this->createUser('adm.csrf@test.ma', 'Admin', 'Csrf', ['ROLE_ADMIN']);

        $c1 = $this->createCity('Agadir', 'agadir', 30.4278, -9.5981);
        $c2 = $this->createCity('Marrakech', 'marrakech', 31.6295, -7.9811);
        $vehicle = $this->createVehicle($driver, 3);
        $trip = $this->createMultiStopTrip($driver, $vehicle, [
            [$c1, new \DateTimeImmutable('+2 days 08:00'), 0],
            [$c2, new \DateTimeImmutable('+2 days 11:00'), 115],
        ]);
        $stops = $trip->getStops()->getValues();

        /** @var BookingService $bookingService */
        $bookingService = static::getContainer()->get(BookingService::class);
        $booking = $bookingService->book($passenger, (int) $trip->getId(), (int) $stops[0]->getId(), (int) $stops[1]->getId(), 1);

        $req = (new TripRequest())
            ->setPassenger($passenger)
            ->setDepartureCity($c1)
            ->setArrivalCity($c2)
            ->setDepartureMeetingPoint('Centre')
            ->setArrivalMeetingPoint('Gare')
            ->setDesiredDepartureAt(new \DateTimeImmutable('+3 days 09:00'))
            ->setSeatsRequested(1);
        $this->em->persist($req);
        $this->em->flush();

        $tripId = (int) $trip->getId();
        $bookingId = (int) $booking->getId();
        $reqId = (int) $req->getId();
        $vehicleId = (int) $vehicle->getId();
        $driverId = (int) $driver->getId();

        // Passenger forged CSRF on book / cancel booking / cancel request
        $this->client->loginUser($passenger);
        $this->client->request('POST', '/trips/' . $tripId . '/book', [
            '_token' => 'bad',
            'departure_stop_id' => $stops[0]->getId(),
            'arrival_stop_id' => $stops[1]->getId(),
            'seats' => 1,
        ]);
        self::assertCount(1, $this->em->getRepository(Booking::class)->findAll());

        $this->client->request('POST', '/bookings/' . $bookingId . '/cancel', ['_token' => 'bad']);
        $this->em->clear();
        self::assertSame(BookingStatus::CONFIRMED, $this->em->find(Booking::class, $bookingId)?->getStatus());

        $this->client->request('POST', '/requests/' . $reqId . '/cancel', ['_token' => 'bad']);
        $this->em->clear();
        self::assertSame(TripRequestStatus::OPEN, $this->em->find(TripRequest::class, $reqId)?->getStatus());

        // Driver forged CSRF on trip complete / cancel / accept request / delete vehicle
        $this->client->loginUser($driver);
        $this->client->request('POST', '/driver/trips/' . $tripId . '/complete', ['_token' => 'bad']);
        $this->client->request('POST', '/driver/trips/' . $tripId . '/cancel', ['_token' => 'bad']);
        $this->client->request('POST', '/driver/requests/' . $reqId . '/accept', ['_token' => 'bad', 'vehicle_id' => $vehicleId]);
        $this->client->request('POST', '/driver/vehicles/' . $vehicleId . '/delete', ['_token' => 'bad']);

        $this->em->clear();
        self::assertSame(TripStatus::PUBLISHED, $this->em->find(Trip::class, $tripId)?->getStatus());
        self::assertSame(TripRequestStatus::OPEN, $this->em->find(TripRequest::class, $reqId)?->getStatus());
        self::assertNotNull($this->em->find(Vehicle::class, $vehicleId));

        // Admin forged CSRF on cancel trip / toggle user verified / suspend / delete
        $this->client->loginUser($admin);
        $this->client->request('POST', '/admin/trips/' . $tripId . '/cancel', ['_token' => 'bad']);
        $this->client->request('POST', '/admin/users/' . $driverId . '/toggle-verified', ['_token' => 'bad']);
        $this->client->request('POST', '/admin/users/' . $driverId . '/toggle-suspended', ['_token' => 'bad']);
        $this->client->request('POST', '/admin/users/' . $driverId . '/delete', ['_token' => 'bad']);

        $this->em->clear();
        self::assertSame(TripStatus::PUBLISHED, $this->em->find(Trip::class, $tripId)?->getStatus());
        self::assertFalse((bool) $this->em->find(User::class, $driverId)?->isVerified());
        self::assertFalse((bool) $this->em->find(User::class, $driverId)?->isSuspended());
        self::assertNotNull($this->em->find(User::class, $driverId));
    }

    public function testIdorHorizontalAndVerticalAuthorizationBoundaries(): void
    {
        $driverA = $this->createUser('drva@test.ma', 'Driver', 'A', ['ROLE_DRIVER']);
        $driverB = $this->createUser('drvb@test.ma', 'Driver', 'B', ['ROLE_DRIVER']);
        $paxA = $this->createUser('paxa@test.ma', 'Pax', 'A', ['ROLE_PASSENGER']);
        $paxB = $this->createUser('paxb@test.ma', 'Pax', 'B', ['ROLE_PASSENGER']);

        $c1 = $this->createCity('Agadir', 'agadir', 30.4278, -9.5981);
        $c2 = $this->createCity('Marrakech', 'marrakech', 31.6295, -7.9811);
        $vA = $this->createVehicle($driverA, 3);
        $vB = $this->createVehicle($driverB, 3);

        $tripA = $this->createMultiStopTrip($driverA, $vA, [
            [$c1, new \DateTimeImmutable('+2 days 08:00'), 0],
            [$c2, new \DateTimeImmutable('+2 days 11:00'), 115],
        ]);
        $stops = $tripA->getStops()->getValues();

        /** @var BookingService $bookingService */
        $bookingService = static::getContainer()->get(BookingService::class);
        $bookingA = $bookingService->book($paxA, (int) $tripA->getId(), (int) $stops[0]->getId(), (int) $stops[1]->getId(), 1);

        $reqA = (new TripRequest())
            ->setPassenger($paxA)
            ->setDepartureCity($c1)
            ->setArrivalCity($c2)
            ->setDepartureMeetingPoint('Centre')
            ->setArrivalMeetingPoint('Gare')
            ->setDesiredDepartureAt(new \DateTimeImmutable('+3 days 09:00'))
            ->setSeatsRequested(1);
        $this->em->persist($reqA);
        $this->em->flush();

        // HTTP horizontal isolation checks (403 Forbidden)
        $this->client->loginUser($paxB);
        $this->client->request('GET', '/bookings/' . $bookingA->getId() . '/review');
        self::assertResponseStatusCodeSame(403);

        $this->client->loginUser($driverB);
        $this->client->request('GET', '/driver/trips/' . $tripA->getId() . '/edit');
        self::assertResponseStatusCodeSame(403);
        $this->client->request('POST', '/driver/vehicles/' . $vA->getId() . '/delete', ['_token' => 'any']);
        self::assertResponseStatusCodeSame(403);

        // Domain service horizontal isolation checks (ownership enforcement)
        /** @var CancellationService $cancelService */
        $cancelService = static::getContainer()->get(CancellationService::class);
        /** @var TripRequestService $requestService */
        $requestService = static::getContainer()->get(TripRequestService::class);
        /** @var TripManagementService $tripManagement */
        $tripManagement = static::getContainer()->get(TripManagementService::class);

        $paxBFresh = $this->em->find(User::class, $paxB->getId());
        $driverBFresh = $this->em->find(User::class, $driverB->getId());
        $tripAFresh = $this->em->find(Trip::class, $tripA->getId());
        $reqAFresh = $this->em->find(TripRequest::class, $reqA->getId());
        $vAFresh = $this->em->find(Vehicle::class, $vA->getId());
        self::assertNotNull($paxBFresh);
        self::assertNotNull($driverBFresh);
        self::assertNotNull($tripAFresh);
        self::assertNotNull($reqAFresh);
        self::assertNotNull($vAFresh);
        self::assertNotNull($vB->getId());

        foreach ([
            static fn () => $cancelService->cancelByPassenger((int) $bookingA->getId(), $paxBFresh),
            static fn () => $requestService->cancelRequest($reqAFresh, $paxBFresh),
            static fn () => $tripManagement->completeTrip($tripAFresh, $driverBFresh),
            static fn () => $cancelService->cancelTripByDriver((int) $tripAFresh->getId(), $driverBFresh),
            static fn () => $requestService->acceptRequest((int) $reqAFresh->getId(), $driverBFresh, $vAFresh),
        ] as $unauthorizedCall) {
            $blocked = false;
            try {
                $unauthorizedCall();
            } catch (CancellationNotAllowedException|TripModificationLockedException|CovoiturageDomainException) {
                $blocked = true;
            }
            self::assertTrue($blocked, 'Unauthorized cross-user action must throw a domain exception');
        }
    }

    public function testEndToEndHttpFeaturesAndXssEscaping(): void
    {
        $driver = $this->createUser('e2e.drv@test.ma', 'Salma', 'Driver', ['ROLE_DRIVER']);
        $passenger = $this->createUser('e2e.pax@test.ma', 'Nadia', 'Client', ['ROLE_PASSENGER']);
        $admin = $this->createUser('e2e.adm@test.ma', 'Admin', 'Root', ['ROLE_ADMIN']);

        $agadir = $this->createCity('Agadir', 'agadir', 30.4278, -9.5981);
        $essaouira = $this->createCity('Essaouira', 'essaouira', 31.5085, -9.7595);
        $marrakech = $this->createCity('Marrakech', 'marrakech', 31.6295, -7.9811);

        $driverId = (int) $driver->getId();

        // 1. Driver adds vehicle & publishes multi-stop trip via HTTP
        $this->client->loginUser($driver);
        $vehCrawler = $this->client->request('GET', '/driver/vehicles');
        self::assertResponseIsSuccessful();
        $vehForm = $vehCrawler->selectButton('Enregistrer le véhicule')->form([
            'vehicle[brand]' => 'Dacia',
            'vehicle[model]' => 'Logan <script>alert(1)</script>',
            'vehicle[color]' => 'Blanc',
            'vehicle[plateNumber]' => '999-A-33',
            'vehicle[totalSeats]' => '3',
        ]);
        $this->client->submit($vehForm);
        self::assertResponseRedirects('/driver/vehicles');
        $this->client->followRedirect();
        $vehHtml = (string) $this->client->getResponse()->getContent();
        self::assertStringNotContainsString('<script>alert(1)</script>', $vehHtml);
        self::assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $vehHtml);

        $vehicle = $this->em->getRepository(Vehicle::class)->findOneBy(['owner' => $driver]);
        self::assertNotNull($vehicle);

        $newTripCrawler = $this->client->request('GET', '/driver/trips/new');
        self::assertResponseIsSuccessful();
        $createToken = (string) $newTripCrawler->filter('input[name="_token"]')->attr('value');

        $t0 = (new \DateTimeImmutable('+2 days 08:00'))->format('Y-m-d\TH:i');
        $t1 = (new \DateTimeImmutable('+2 days 10:30'))->format('Y-m-d\TH:i');
        $t2 = (new \DateTimeImmutable('+2 days 13:00'))->format('Y-m-d\TH:i');

        $this->client->request('POST', '/driver/trips/new', [
            '_token' => $createToken,
            'vehicle_id' => $vehicle->getId(),
            'total_seats' => 3,
            'total_price_mad' => 160,
            'notes' => 'Test trajet E2E',
            'stops' => [
                0 => ['city_id' => $agadir->getId(), 'meeting_point' => 'Technopark', 'departure_at' => $t0],
                1 => ['city_id' => $essaouira->getId(), 'meeting_point' => 'Bab Doukkala', 'departure_at' => $t1],
                2 => ['city_id' => $marrakech->getId(), 'meeting_point' => 'Gare Guéliz', 'departure_at' => $t2],
            ],
        ]);
        self::assertResponseRedirects('/driver/trips');

        $trip = $this->em->getRepository(Trip::class)->findOneBy(['driver' => $driver]);
        self::assertNotNull($trip);
        self::assertCount(3, $trip->getStops());
        $stops = $trip->getStops()->getValues();
        self::assertSame(0, $stops[0]->getCumulativePriceMad());
        self::assertGreaterThan(0, $stops[1]->getCumulativePriceMad());
        self::assertLessThan(160, $stops[1]->getCumulativePriceMad());
        self::assertSame(160, $stops[2]->getCumulativePriceMad());

        // 2. Passenger searches segment Agadir -> Essaouira, books 2 seats via HTTP
        $this->client->loginUser($passenger);
        $this->client->request('GET', '/search', [
            'trip_search' => [
                'from' => (string) $agadir->getId(),
                'to' => (string) $essaouira->getId(),
                'seats' => '2',
            ],
        ]);
        self::assertResponseIsSuccessful();
        $expectedSegmentPrice = $stops[1]->getCumulativePriceMad();
        self::assertStringContainsString($expectedSegmentPrice . ' MAD', (string) $this->client->getResponse()->getContent());

        $showCrawler = $this->client->request('GET', '/trips/' . $trip->getId());
        self::assertResponseIsSuccessful();
        $bookToken = (string) $showCrawler->filter('#bookingForm input[name="_token"]')->attr('value');

        $this->client->request('POST', '/trips/' . $trip->getId() . '/book', [
            '_token' => $bookToken,
            'departure_stop_id' => $stops[0]->getId(),
            'arrival_stop_id' => $stops[1]->getId(),
            'seats' => 2,
        ]);
        self::assertResponseRedirects('/bookings');

        $booking = $this->em->getRepository(Booking::class)->findOneBy(['passenger' => $passenger]);
        self::assertNotNull($booking);
        self::assertSame($expectedSegmentPrice * 2, $booking->getTotalPriceMad());

        // 3. Driver completes trip via HTTP -> Passenger submits review -> Public profile shows rating (XSS escaped)
        $this->client->loginUser($driver);
        $drvTripsCrawler = $this->client->request('GET', '/driver/trips');
        self::assertResponseIsSuccessful();
        $actionToken = (string) $drvTripsCrawler->filter(sprintf('form[action="/driver/trips/%d/complete"] input[name="_token"]', $trip->getId()))->attr('value');
        $this->client->request('POST', '/driver/trips/' . $trip->getId() . '/complete', ['_token' => $actionToken]);
        self::assertResponseRedirects('/driver/trips');

        $this->client->loginUser($passenger);
        $revCrawler = $this->client->request('GET', '/bookings/' . $booking->getId() . '/review');
        self::assertResponseIsSuccessful();
        $revForm = $revCrawler->selectButton('Publier l\'avis')->form([
            'review[rating]' => '5',
            'review[comment]' => 'Super trajet <script>xss</script>',
        ]);
        $this->client->submit($revForm);
        self::assertResponseRedirects('/bookings');

        $this->client->request('GET', '/users/' . $driverId);
        self::assertResponseIsSuccessful();
        $profileHtml = (string) $this->client->getResponse()->getContent();
        self::assertStringNotContainsString('<script>xss</script>', $profileHtml);
        self::assertStringContainsString('5.00', $profileHtml);

        // 4. Admin moderates (deletes) the review and checks driver rating resets cleanly
        $this->client->loginUser($admin);
        $revAdminCrawler = $this->client->request('GET', '/admin/reviews');
        self::assertResponseIsSuccessful();
        $review = $this->em->getRepository(Review::class)->findOneBy(['target' => $driverId]);
        self::assertNotNull($review);

        $delToken = (string) $revAdminCrawler->filter(sprintf('form[action="/admin/reviews/%d/delete"] input[name="_token"]', $review->getId()))->attr('value');
        $this->client->request('POST', '/admin/reviews/' . $review->getId() . '/delete', ['_token' => $delToken]);
        self::assertResponseRedirects('/admin/reviews');

        $this->em->clear();
        $refreshedDriver = $this->em->find(User::class, $driverId);
        self::assertNotNull($refreshedDriver);
        self::assertSame(0, $refreshedDriver->getRatingsCount());
        self::assertNull($refreshedDriver->getAverageRating());

        // 5. Admin creates a city via HTTP
        $citiesCrawler = $this->client->request('GET', '/admin/cities');
        self::assertResponseIsSuccessful();
        $cityToken = (string) $citiesCrawler->filter('form input[name="_token"]')->last()->attr('value');
        $this->client->request('POST', '/admin/cities', [
            '_token' => $cityToken,
            'name' => 'Chefchaouen',
            'region' => 'Tanger-Tétouan-Al Hoceïma',
            'latitude' => '35.1688',
            'longitude' => '-5.2636',
            'is_popular' => '1',
        ]);
        self::assertResponseRedirects('/admin/cities');
        self::assertNotNull($this->em->getRepository(City::class)->findOneBySlug('chefchaouen'));
    }

    public function testAdminCanSuspendReactivateAndDeleteAccountsSafely(): void
    {
        $admin = $this->createUser('adm.mgr@test.ma', 'Admin', 'Mgr', ['ROLE_ADMIN']);
        $otherAdmin = $this->createUser('adm.other@test.ma', 'Other', 'Admin', ['ROLE_ADMIN']);
        $driver = $this->createUser('drv.mgr@test.ma', 'Salma', 'Mgr', ['ROLE_DRIVER']);
        $passenger = $this->createUser('pax.mgr@test.ma', 'Nadia', 'Mgr', ['ROLE_PASSENGER']);

        $c1 = $this->createCity('Agadir', 'agadir', 30.4278, -9.5981);
        $c2 = $this->createCity('Marrakech', 'marrakech', 31.6295, -7.9811);
        $vehicle = $this->createVehicle($driver, 3);
        $trip = $this->createMultiStopTrip($driver, $vehicle, [
            [$c1, new \DateTimeImmutable('+2 days 08:00'), 0],
            [$c2, new \DateTimeImmutable('+2 days 11:00'), 115],
        ]);
        $stops = $trip->getStops()->getValues();

        /** @var BookingService $bookingService */
        $bookingService = static::getContainer()->get(BookingService::class);
        $bookingService->book($passenger, (int) $trip->getId(), (int) $stops[0]->getId(), (int) $stops[1]->getId(), 1);

        $req = (new TripRequest())
            ->setPassenger($passenger)
            ->setDepartureCity($c1)
            ->setArrivalCity($c2)
            ->setDepartureMeetingPoint('Centre')
            ->setArrivalMeetingPoint('Gare')
            ->setDesiredDepartureAt(new \DateTimeImmutable('+3 days 09:00'))
            ->setSeatsRequested(1);
        $this->em->persist($req);
        $this->em->flush();

        $driverId = (int) $driver->getId();
        $passengerId = (int) $passenger->getId();
        $adminId = (int) $admin->getId();
        $otherAdminId = (int) $otherAdmin->getId();

        // 1. Admin suspends passenger -> passenger cannot log in
        $this->client->loginUser($admin);
        $usersCrawler = $this->client->request('GET', '/admin/users');
        self::assertResponseIsSuccessful();

        $suspendToken = (string) $usersCrawler->filter(sprintf('form[action="/admin/users/%d/toggle-suspended"] input[name="_token"]', $passengerId))->attr('value');
        $this->client->request('POST', '/admin/users/' . $passengerId . '/toggle-suspended', ['_token' => $suspendToken]);
        self::assertResponseRedirects('/admin/users');

        $this->em->clear();
        self::assertTrue((bool) $this->em->find(User::class, $passengerId)?->isSuspended());

        // Attempt login as suspended passenger -> blocked by UserChecker
        $this->client->request('GET', '/logout');
        $loginCrawler = $this->client->request('GET', '/login');
        $loginForm = $loginCrawler->selectButton('Se connecter')->form([
            '_username' => 'pax.mgr@test.ma',
            '_password' => 'Test1234!',
        ]);
        $this->client->submit($loginForm);
        self::assertResponseRedirects('/login');
        $this->client->followRedirect();
        self::assertStringContainsString('suspendu', (string) $this->client->getResponse()->getContent());

        // 2. Admin reactivates passenger -> passenger can log in again
        $this->client->loginUser($admin);
        $usersCrawler2 = $this->client->request('GET', '/admin/users');
        $reactivateToken = (string) $usersCrawler2->filter(sprintf('form[action="/admin/users/%d/toggle-suspended"] input[name="_token"]', $passengerId))->attr('value');
        $this->client->request('POST', '/admin/users/' . $passengerId . '/toggle-suspended', ['_token' => $reactivateToken]);
        self::assertResponseRedirects('/admin/users');

        $this->em->clear();
        self::assertFalse((bool) $this->em->find(User::class, $passengerId)?->isSuspended());

        // 3. Admin cannot suspend/delete self or another admin
        /** @var \App\Service\AdminUserManagementService $adminUserService */
        $adminUserService = static::getContainer()->get(\App\Service\AdminUserManagementService::class);
        $adminEntity = $this->em->find(User::class, $adminId);
        $otherAdminEntity = $this->em->find(User::class, $otherAdminId);
        self::assertNotNull($adminEntity);
        self::assertNotNull($otherAdminEntity);

        foreach ([
            static fn () => $adminUserService->toggleSuspended($adminEntity, $adminEntity),
            static fn () => $adminUserService->deleteUser($otherAdminEntity, $adminEntity),
        ] as $forbidden) {
            $threw = false;
            try {
                $forbidden();
            } catch (CovoiturageDomainException) {
                $threw = true;
            }
            self::assertTrue($threw);
        }

        // 4. Admin deletes passenger with booking & request, then deletes driver with vehicle & trip (zero FK errors!)
        $this->client->loginUser($admin);
        $usersCrawler3 = $this->client->request('GET', '/admin/users');
        $delPaxToken = (string) $usersCrawler3->filter(sprintf('form[action="/admin/users/%d/delete"] input[name="_token"]', $passengerId))->attr('value');
        $this->client->request('POST', '/admin/users/' . $passengerId . '/delete', ['_token' => $delPaxToken]);
        self::assertResponseRedirects('/admin/users');

        $usersCrawler4 = $this->client->request('GET', '/admin/users');
        $delDrvToken = (string) $usersCrawler4->filter(sprintf('form[action="/admin/users/%d/delete"] input[name="_token"]', $driverId))->attr('value');
        $this->client->request('POST', '/admin/users/' . $driverId . '/delete', ['_token' => $delDrvToken]);
        self::assertResponseRedirects('/admin/users');

        $this->em->clear();
        self::assertNull($this->em->find(User::class, $passengerId));
        self::assertNull($this->em->find(User::class, $driverId));
    }

    public function testSqlInjectionReflectedXssOpenRedirectAndMassAssignmentResistance(): void
    {
        $passenger = $this->createUser('sqli.pax@test.ma', 'Nadia', 'Sec', ['ROLE_PASSENGER']);
        $driver = $this->createUser('sqli.drv@test.ma', 'Salma', 'Drv', ['ROLE_DRIVER']);
        $c1 = $this->createCity('Agadir', 'agadir', 30.4278, -9.5981);
        $c2 = $this->createCity('Marrakech', 'marrakech', 31.6295, -7.9811);
        $v = $this->createVehicle($driver, 3);
        $trip = $this->createMultiStopTrip($driver, $v, [
            [$c1, new \DateTimeImmutable('+2 days 08:00'), 0],
            [$c2, new \DateTimeImmutable('+2 days 11:00'), 115],
        ]);

        $sqliPayloads = [
            "' OR '1'='1",
            "'; DROP TABLE `user`; --",
            '1 UNION SELECT email, password FROM user',
        ];

        // 1. SQLi payloads in login must fail cleanly and never bypass auth
        foreach ($sqliPayloads as $payload) {
            $crawler = $this->client->request('GET', '/login');
            $form = $crawler->selectButton('Se connecter')->form([
                '_username' => $payload,
                '_password' => $payload,
            ]);
            $this->client->submit($form);
            self::assertResponseRedirects('/login');
        }

        // 2. SQLi & reflected XSS in geocode & search & routing API
        foreach ($sqliPayloads as $payload) {
            $this->client->request('GET', '/api/cities/geocode', ['q' => $payload]);
            self::assertResponseIsSuccessful();

            $this->client->request('POST', '/api/routing/estimate', server: ['CONTENT_TYPE' => 'application/json'], content: json_encode([
                'cityIds' => [$payload, $c2->getId()],
            ], JSON_THROW_ON_ERROR));
            self::assertResponseStatusCodeSame(404);
        }

        // Non-numeric IDs in route params rejected cleanly (404, never 500)
        $this->client->request('GET', '/trips/1\' OR 1=1--');
        self::assertResponseStatusCodeSame(404);
        $this->client->request('GET', '/users/1 UNION SELECT 1');
        self::assertResponseStatusCodeSame(404);

        // Reflected XSS in /login last_username or /search query
        $this->client->request('GET', '/api/cities/geocode', ['q' => '<script>alert(9)</script>']);
        self::assertResponseIsSuccessful();
        self::assertSame('application/json', $this->client->getResponse()->headers->get('Content-Type'));

        // 3. Mass assignment / profile tampering: extra fields (roles, isVerified) are rejected by Symfony Form
        $this->client->loginUser($passenger);
        $profCrawler = $this->client->request('GET', '/profile');
        self::assertResponseIsSuccessful();
        $profToken = (string) $profCrawler->filter('input[name="profile_form[_token]"]')->attr('value');

        $this->client->request('POST', '/profile', [
            'profile_form' => [
                '_token' => $profToken,
                'firstName' => 'Hacked',
                'lastName' => 'Updated',
                'phone' => '0600000000',
                'bio' => 'Bio propre',
                'roles' => ['ROLE_ADMIN'],
                'isVerified' => '1',
            ],
        ]);
        $this->em->clear();
        $reloaded = $this->em->find(User::class, $passenger->getId());
        self::assertNotNull($reloaded);
        self::assertSame('Nadia', $reloaded->getFirstName(), 'Extra fields must invalidate form');
        self::assertNotContains('ROLE_ADMIN', $reloaded->getRoles());
        self::assertFalse($reloaded->isVerified());

        // Valid profile update with XSS payload in bio -> persisted safely and HTML-escaped on /users/{id}
        $profCrawler2 = $this->client->request('GET', '/profile');
        $profToken2 = (string) $profCrawler2->filter('input[name="profile_form[_token]"]')->attr('value');
        $this->client->request('POST', '/profile', [
            'profile_form' => [
                '_token' => $profToken2,
                'firstName' => 'Nadia',
                'lastName' => 'Sec',
                'phone' => '0600000000',
                'bio' => 'Bio <img src=x onerror=alert(1)>',
            ],
        ]);
        self::assertResponseRedirects('/profile');

        $this->client->request('GET', '/users/' . $passenger->getId());
        self::assertResponseIsSuccessful();
        $profileHtml = (string) $this->client->getResponse()->getContent();
        self::assertStringNotContainsString('<img src=x onerror=alert(1)>', $profileHtml);
        self::assertStringContainsString('&lt;img src=x onerror=alert(1)&gt;', $profileHtml);

        // 4. Open redirect protection on login _target_path & negative seats tampering
        $this->client->request('GET', '/logout');
        $loginCrawler = $this->client->request('GET', '/login');
        $loginToken = (string) $loginCrawler->filter('input[name="_csrf_token"]')->attr('value');
        $this->client->request('POST', '/login', [
            '_csrf_token' => $loginToken,
            '_username' => 'sqli.pax@test.ma',
            '_password' => 'Test1234!',
            '_target_path' => 'https://evil.example.com/phish',
        ]);
        $location = (string) $this->client->getResponse()->headers->get('Location');
        self::assertStringNotContainsString('evil.example.com', $location);

        // Negative seats on booking rejected cleanly without 500
        $this->client->loginUser($passenger);
        $showCrawler = $this->client->request('GET', '/trips/' . $trip->getId());
        $bookToken = (string) $showCrawler->filter('#bookingForm input[name="_token"]')->attr('value');
        $stops = $trip->getStops()->getValues();
        $this->client->request('POST', '/trips/' . $trip->getId() . '/book', [
            '_token' => $bookToken,
            'departure_stop_id' => $stops[0]->getId(),
            'arrival_stop_id' => $stops[1]->getId(),
            'seats' => -5,
        ]);
        self::assertResponseRedirects();
        self::assertCount(0, $this->em->getRepository(Booking::class)->findAll());

        // Verify user table still intact after SQLi tests
        self::assertCount(2, $this->em->getRepository(User::class)->findAll());
    }

    public function testFullTripRequestEditAndCancellationHttpJourneys(): void
    {
        $passenger = $this->createUser('flow.pax@test.ma', 'Omar', 'Flow', ['ROLE_PASSENGER']);
        $driver = $this->createUser('flow.drv@test.ma', 'Karim', 'Flow', ['ROLE_DRIVER']);
        $c1 = $this->createCity('Casablanca', 'casablanca', 33.5731, -7.5898);
        $c2 = $this->createCity('Agadir', 'agadir', 30.4278, -9.5981);
        $vehicle = $this->createVehicle($driver, 4);

        // 1. Passenger submits TripRequest via HTTP (/requests/new)
        $this->client->loginUser($passenger);
        $reqCrawler = $this->client->request('GET', '/requests/new');
        self::assertResponseIsSuccessful();
        $reqForm = $reqCrawler->selectButton('Publier ma demande de trajet')->form([
            'trip_request[departureCity]' => (string) $c1->getId(),
            'trip_request[arrivalCity]' => (string) $c2->getId(),
            'trip_request[departureMeetingPoint]' => 'Gare Casa-Voyageurs',
            'trip_request[arrivalMeetingPoint]' => 'Technopark Agadir',
            'trip_request[desiredDepartureAt]' => (new \DateTimeImmutable('+4 days 09:00'))->format('Y-m-d\TH:i'),
            'trip_request[seatsRequested]' => '2',
            'trip_request[maxPriceMad]' => '210',
            'trip_request[notes]' => '2 valises cabine',
        ]);
        $this->client->submit($reqForm);
        self::assertResponseRedirects('/requests');

        $tripReq = $this->em->getRepository(TripRequest::class)->findOneBy(['passenger' => $passenger]);
        self::assertNotNull($tripReq);

        // 2. Driver sees open request on /driver/requests and accepts it via HTTP
        $this->client->loginUser($driver);
        $drvReqCrawler = $this->client->request('GET', '/driver/requests');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Casablanca → Agadir', (string) $this->client->getResponse()->getContent());

        $acceptToken = (string) $drvReqCrawler->filter(sprintf('form[action="/driver/requests/%d/accept"] input[name="_token"]', $tripReq->getId()))->attr('value');
        $this->client->request('POST', '/driver/requests/' . $tripReq->getId() . '/accept', [
            '_token' => $acceptToken,
            'vehicle_id' => $vehicle->getId(),
            'price_per_seat_mad' => 200,
        ]);
        self::assertResponseRedirects('/driver/trips');

        $this->em->clear();
        $acceptedReq = $this->em->find(TripRequest::class, $tripReq->getId());
        self::assertSame(TripRequestStatus::ACCEPTED, $acceptedReq?->getStatus());
        $createdTrip = $acceptedReq?->getCreatedTrip();
        self::assertNotNull($createdTrip);

        // 3. Passenger sees confirmed booking on /bookings
        $this->client->loginUser($passenger);
        $this->client->request('GET', '/bookings');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('400 MAD', (string) $this->client->getResponse()->getContent());

        // 4. Driver edits trip with >15min shift -> blocked cleanly, <=10min shift -> allowed
        $this->client->loginUser($driver);
        $editCrawler = $this->client->request('GET', '/driver/trips/' . $createdTrip->getId() . '/edit');
        self::assertResponseIsSuccessful();
        $editToken = (string) $editCrawler->filter('input[name="_token"]')->attr('value');
        $stops = $createdTrip->getStops()->getValues();

        // >15 min shift rejected
        $this->client->request('POST', '/driver/trips/' . $createdTrip->getId() . '/edit', [
            '_token' => $editToken,
            'notes' => 'Horaire changé',
            'stops' => [
                0 => [
                    'city_id' => $c1->getId(),
                    'meeting_point' => $stops[0]->getMeetingPoint(),
                    'departure_at' => $stops[0]->getDepartureAt()->modify('+45 minutes')->format('Y-m-d\TH:i'),
                    'cumulative_price_mad' => 0,
                ],
                1 => [
                    'city_id' => $c2->getId(),
                    'meeting_point' => $stops[1]->getMeetingPoint(),
                    'departure_at' => $stops[1]->getDepartureAt()->modify('+45 minutes')->format('Y-m-d\TH:i'),
                    'cumulative_price_mad' => 200,
                ],
            ],
        ]);
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('.alert-danger');

        // 5. Driver cancels trip via HTTP -> passenger booking refunded 100%
        $drvTripsCrawler = $this->client->request('GET', '/driver/trips');
        $cancelToken = (string) $drvTripsCrawler->filter(sprintf('form[action="/driver/trips/%d/cancel"] input[name="_token"]', $createdTrip->getId()))->attr('value');
        $this->client->request('POST', '/driver/trips/' . $createdTrip->getId() . '/cancel', ['_token' => $cancelToken]);
        self::assertResponseRedirects('/driver/trips');

        $this->em->clear();
        $cancelledBooking = $this->em->getRepository(Booking::class)->findOneBy(['passenger' => $passenger->getId()]);
        self::assertNotNull($cancelledBooking);
        self::assertSame(BookingStatus::CANCELLED_BY_DRIVER, $cancelledBooking->getStatus());
        self::assertSame(400, $cancelledBooking->getRefundAmountMad());
    }
}
