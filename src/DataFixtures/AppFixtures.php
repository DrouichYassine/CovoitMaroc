<?php

declare(strict_types=1);

namespace App\DataFixtures;

use App\Entity\Booking;
use App\Entity\City;
use App\Entity\Review;
use App\Entity\Trip;
use App\Entity\TripRequest;
use App\Entity\TripStop;
use App\Entity\User;
use App\Entity\Vehicle;
use App\Enum\BookingStatus;
use App\Enum\PaymentStatus;
use App\Enum\ReviewDirection;
use App\Enum\TripRequestStatus;
use App\Enum\TripStatus;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Persistence\ObjectManager;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class AppFixtures extends Fixture
{
    public function __construct(
        private readonly UserPasswordHasherInterface $passwordHasher,
    ) {
    }

    public function load(ObjectManager $manager): void
    {
        $cities = $this->createCities($manager);
        $users = $this->createUsers($manager);
        $vehicles = $this->createVehicles($manager, $users);

        $this->createUpcomingTripsAndBookings($manager, $cities, $users, $vehicles);
        $this->createCompletedAndCancelledTrips($manager, $cities, $users, $vehicles);
        $this->createTripRequests($manager, $cities, $users);

        $manager->flush();
    }

    /** @return array<string, City> */
    private function createCities(ObjectManager $manager): array
    {
        $data = [
            ['Agadir', 'agadir', 'Souss-Massa', 30.4278, -9.5981, true],
            ['Marrakech', 'marrakech', 'Marrakech-Safi', 31.6295, -7.9811, true],
            ['Essaouira', 'essaouira', 'Marrakech-Safi', 31.5085, -9.7595, true],
            ['Casablanca', 'casablanca', 'Casablanca-Settat', 33.5731, -7.5898, true],
            ['Rabat', 'rabat', 'Rabat-Salé-Kénitra', 34.0209, -6.8416, true],
            ['Tanger', 'tanger', 'Tanger-Tétouan-Al Hoceïma', 35.7595, -5.8340, true],
            ['Fès', 'fes', 'Fès-Meknès', 34.0181, -5.0078, true],
            ['Meknès', 'meknes', 'Fès-Meknès', 33.8935, -5.5473, false],
            ['Ouarzazate', 'ouarzazate', 'Drâa-Tafilalet', 30.9335, -6.9370, false],
            ['Taroudant', 'taroudant', 'Souss-Massa', 30.4703, -8.8769, false],
            ['Tiznit', 'tiznit', 'Souss-Massa', 29.6974, -9.7316, false],
            ['El Jadida', 'el-jadida', 'Casablanca-Settat', 33.2316, -8.5007, false],
            ['Safi', 'safi', 'Marrakech-Safi', 32.2994, -9.2372, false],
            ['Béni Mellal', 'beni-mellal', 'Béni Mellal-Khénifra', 32.3373, -6.3498, false],
            ['Kénitra', 'kenitra', 'Rabat-Salé-Kénitra', 34.2610, -6.5802, false],
            ['Oujda', 'oujda', 'Oriental', 34.6814, -1.9086, false],
        ];

        $cities = [];
        foreach ($data as [$name, $slug, $region, $lat, $lon, $popular]) {
            $city = (new City())
                ->setName($name)
                ->setSlug($slug)
                ->setRegion($region)
                ->setLatitude($lat)
                ->setLongitude($lon)
                ->setIsPopular($popular);
            $manager->persist($city);
            $cities[$slug] = $city;
        }

        return $cities;
    }

    /** @return array<string, User> */
    private function createUsers(ObjectManager $manager): array
    {
        $specs = [
            'admin' => [
                'email' => 'admin@covoit-maroc.ma',
                'roles' => ['ROLE_ADMIN'],
                'firstName' => 'Admin',
                'lastName' => 'EMC',
                'phone' => '+212 6 00 00 00 01',
                'bio' => 'Équipe de modération et support de la plateforme CovoitMaroc.',
                'verified' => true,
            ],
            'salma' => [
                'email' => 'salma@covoit-maroc.ma',
                'roles' => ['ROLE_DRIVER', 'ROLE_PASSENGER'],
                'firstName' => 'Salma',
                'lastName' => 'Bennani',
                'phone' => '+212 6 61 23 45 67',
                'bio' => 'Consultante entre Agadir et Casablanca, je voyage souvent le week-end avec plaisir.',
                'verified' => true,
            ],
            'youssef' => [
                'email' => 'youssef@covoit-maroc.ma',
                'roles' => ['ROLE_DRIVER', 'ROLE_PASSENGER'],
                'firstName' => 'Youssef',
                'lastName' => 'El Amrani',
                'phone' => '+212 6 62 98 76 54',
                'bio' => 'Ingénieur basé au Technopark d\'Agadir, conduite calme et ponctuelle.',
                'verified' => true,
            ],
            'karim' => [
                'email' => 'karim@covoit-maroc.ma',
                'roles' => ['ROLE_DRIVER', 'ROLE_PASSENGER'],
                'firstName' => 'Karim',
                'lastName' => 'Tazi',
                'phone' => '+212 6 63 11 22 33',
                'bio' => 'Amateur de road-trips sur l\'axe Marrakech - Fès et côte atlantique.',
                'verified' => true,
            ],
            'nadia' => [
                'email' => 'nadia@covoit-maroc.ma',
                'roles' => ['ROLE_PASSENGER'],
                'firstName' => 'Nadia',
                'lastName' => 'Chraïbi',
                'phone' => '+212 6 64 44 55 66',
                'bio' => 'Passagère régulière sur Casablanca - Rabat - Tanger.',
                'verified' => true,
            ],
            'omar' => [
                'email' => 'omar@covoit-maroc.ma',
                'roles' => ['ROLE_PASSENGER'],
                'firstName' => 'Omar',
                'lastName' => 'Idrissi',
                'phone' => '+212 6 65 77 88 99',
                'bio' => 'Étudiant en master, toujours à l\'heure au point de rendez-vous.',
                'verified' => false,
            ],
        ];

        $users = [];
        foreach ($specs as $key => $spec) {
            $user = (new User())
                ->setEmail($spec['email'])
                ->setRoles($spec['roles'])
                ->setFirstName($spec['firstName'])
                ->setLastName($spec['lastName'])
                ->setPhone($spec['phone'])
                ->setBio($spec['bio'])
                ->setIsVerified($spec['verified']);
            $user->setPassword($this->passwordHasher->hashPassword($user, 'Demo2026!'));
            $manager->persist($user);
            $users[$key] = $user;
        }

        return $users;
    }

    /**
     * @param array<string, User> $users
     * @return array<string, Vehicle>
     */
    private function createVehicles(ObjectManager $manager, array $users): array
    {
        $specs = [
            'dacia' => [$users['salma'], 'Dacia', 'Sandero Stepway', 'Gris Comète', '12456-A-33', 3, ['Climatisation', 'Bagages moyens', 'Non-fumeur']],
            'clio' => [$users['youssef'], 'Renault', 'Clio 5', 'Blanc Glacier', '45891-B-33', 3, ['Climatisation', 'Musique', 'USB']],
            'peugeot' => [$users['karim'], 'Peugeot', '2008', 'Bleu Vertigo', '78210-A-26', 4, ['Climatisation', 'Grand coffre', 'Non-fumeur']],
        ];

        $vehicles = [];
        foreach ($specs as $key => [$owner, $brand, $model, $color, $plate, $seats, $options]) {
            $vehicle = (new Vehicle())
                ->setOwner($owner)
                ->setBrand($brand)
                ->setModel($model)
                ->setColor($color)
                ->setPlateNumber($plate)
                ->setTotalSeats($seats)
                ->setComfortOptions($options);
            $manager->persist($vehicle);
            $vehicles[$key] = $vehicle;
        }

        return $vehicles;
    }

    /**
     * @param array<string, City> $cities
     * @param array<string, User> $users
     * @param array<string, Vehicle> $vehicles
     */
    private function createUpcomingTripsAndBookings(
        ObjectManager $manager,
        array $cities,
        array $users,
        array $vehicles,
    ): void {
        $baseDay1 = (new \DateTimeImmutable('+2 days'))->setTime(8, 0);
        $baseDay2 = (new \DateTimeImmutable('+3 days'))->setTime(9, 30);
        $baseDay3 = (new \DateTimeImmutable('+4 days'))->setTime(7, 30);
        $baseDay4 = (new \DateTimeImmutable('+5 days'))->setTime(14, 0);

        // Trip 1: Agadir -> Essaouira -> Marrakech -> Casablanca (demonstrates segment seat reuse!)
        $trip1 = $this->buildTrip(
            $manager,
            $users['salma'],
            $vehicles['dacia'],
            3,
            560.0,
            415,
            250,
            'Départ ponctuel devant le Technopark. Pause café de 15 min à Essaouira.',
            [
                [$cities['agadir'], 'Technopark Souss Massa, Agadir', $baseDay1, 0.0, 0, 0],
                [$cities['essaouira'], 'Bab Doukkala / Gare routière, Essaouira', $baseDay1->modify('+165 minutes'), 175.0, 165, 80],
                [$cities['marrakech'], 'Gare ONCF Guéliz, Marrakech', $baseDay1->modify('+315 minutes'), 352.0, 315, 160],
                [$cities['casablanca'], 'Gare Casa-Voyageurs, Casablanca', $baseDay1->modify('+465 minutes'), 560.0, 465, 250],
            ]
        );

        // Passenger Nadia books Agadir -> Essaouira (2 seats). Essaouira -> Casablanca stays free for 3 seats!
        $stops1 = $trip1->getStops()->getValues();
        $this->createBooking($manager, 'COV-DEMO-1001', $trip1, $users['nadia'], $stops1[0], $stops1[1], 2);
        // Passenger Omar books Marrakech -> Casablanca (1 seat)
        $this->createBooking($manager, 'COV-DEMO-1002', $trip1, $users['omar'], $stops1[2], $stops1[3], 1);

        // Trip 2: Agadir -> Marrakech -> Casablanca (direct highway)
        $trip2 = $this->buildTrip(
            $manager,
            $users['youssef'],
            $vehicles['clio'],
            3,
            462.0,
            305,
            210,
            'Autoroute A3 via Marrakech, climatisé, 1 bagage cabine par personne.',
            [
                [$cities['agadir'], 'Place El Amal, Agadir', $baseDay2, 0.0, 0, 0],
                [$cities['marrakech'], 'Péage Marrakech Palmeraie', $baseDay2->modify('+160 minutes'), 250.0, 160, 115],
                [$cities['casablanca'], 'Station Tramway Gare Oasis, Casablanca', $baseDay2->modify('+305 minutes'), 462.0, 305, 210],
            ]
        );
        $stops2 = $trip2->getStops()->getValues();
        $this->createBooking($manager, 'COV-DEMO-1003', $trip2, $users['karim'], $stops2[0], $stops2[1], 1);

        // Trip 3: Marrakech -> Béni Mellal -> Fès
        $this->buildTrip(
            $manager,
            $users['karim'],
            $vehicles['peugeot'],
            4,
            485.0,
            370,
            220,
            'Route nationale panoramique via Béni Mellal et Khénifra.',
            [
                [$cities['marrakech'], 'Place 16 Novembre, Guéliz', $baseDay3, 0.0, 0, 0],
                [$cities['beni-mellal'], 'Centre-ville / Rond-point Ain Asserdoun', $baseDay3->modify('+150 minutes'), 195.0, 150, 90],
                [$cities['fes'], 'Gare ONCF Fès Ville Nouvelle', $baseDay3->modify('+370 minutes'), 485.0, 370, 220],
            ]
        );

        // Trip 4: Tanger -> Kénitra -> Rabat -> Casablanca
        $this->buildTrip(
            $manager,
            $users['karim'],
            $vehicles['peugeot'],
            4,
            340.0,
            220,
            155,
            'Trajet rapide par autoroute A5/A1.',
            [
                [$cities['tanger'], 'Gare Tanger-Ville', $baseDay4, 0.0, 0, 0],
                [$cities['kenitra'], 'Gare Kénitra Centre', $baseDay4->modify('+125 minutes'), 205.0, 125, 95],
                [$cities['rabat'], 'Gare Rabat-Agdal', $baseDay4->modify('+160 minutes'), 250.0, 160, 115],
                [$cities['casablanca'], 'Bd Zerktouni / Twin Center', $baseDay4->modify('+220 minutes'), 340.0, 220, 155],
            ]
        );

        // Trip 5: Agadir -> Taroudant -> Ouarzazate
        $this->buildTrip(
            $manager,
            $users['youssef'],
            $vehicles['clio'],
            3,
            365.0,
            310,
            165,
            'Départ matinée, idéal pour rejoindre Ouarzazate tranquillement.',
            [
                [$cities['agadir'], 'Salam / Souk El Had, Agadir', $baseDay4->modify('+1 day'), 0.0, 0, 0],
                [$cities['taroudant'], 'Bab Zorgane, Taroudant', $baseDay4->modify('+1 day +70 minutes'), 85.0, 70, 40],
                [$cities['ouarzazate'], 'Avenue Mohammed V, Ouarzazate', $baseDay4->modify('+1 day +310 minutes'), 365.0, 310, 165],
            ]
        );
    }

    /**
     * @param array<string, City> $cities
     * @param array<string, User> $users
     * @param array<string, Vehicle> $vehicles
     */
    private function createCompletedAndCancelledTrips(
        ObjectManager $manager,
        array $cities,
        array $users,
        array $vehicles,
    ): void {
        $pastDay = (new \DateTimeImmutable('-5 days'))->setTime(8, 30);

        // Completed trip with reviews
        $completedTrip = $this->buildTrip(
            $manager,
            $users['salma'],
            $vehicles['dacia'],
            3,
            250.0,
            175,
            115,
            'Trajet effectué sans encombre.',
            [
                [$cities['agadir'], 'Technopark Souss Massa, Agadir', $pastDay, 0.0, 0, 0],
                [$cities['marrakech'], 'Gare ONCF Guéliz, Marrakech', $pastDay->modify('+175 minutes'), 250.0, 175, 115],
            ],
            TripStatus::COMPLETED
        );

        $stopsCompleted = $completedTrip->getStops()->getValues();
        $b1 = $this->createBooking(
            $manager,
            'COV-DEMO-0901',
            $completedTrip,
            $users['omar'],
            $stopsCompleted[0],
            $stopsCompleted[1],
            1,
            BookingStatus::COMPLETED
        );
        $b2 = $this->createBooking(
            $manager,
            'COV-DEMO-0902',
            $completedTrip,
            $users['youssef'],
            $stopsCompleted[0],
            $stopsCompleted[1],
            1,
            BookingStatus::COMPLETED
        );

        $r1 = (new Review())
            ->setTrip($completedTrip)
            ->setBooking($b1)
            ->setAuthor($users['omar'])
            ->setTarget($users['salma'])
            ->setDirection(ReviewDirection::PASSENGER_TO_DRIVER)
            ->setRating(5)
            ->setComment('Conduite très agréable et départ à l\'heure pile.');
        $r2 = (new Review())
            ->setTrip($completedTrip)
            ->setBooking($b2)
            ->setAuthor($users['youssef'])
            ->setTarget($users['salma'])
            ->setDirection(ReviewDirection::PASSENGER_TO_DRIVER)
            ->setRating(5)
            ->setComment('Voiture confortable, échange très convivial tout le trajet.');
        $r3 = (new Review())
            ->setTrip($completedTrip)
            ->setBooking($b1)
            ->setAuthor($users['salma'])
            ->setTarget($users['omar'])
            ->setDirection(ReviewDirection::DRIVER_TO_PASSENGER)
            ->setRating(5)
            ->setComment('Passager ponctuel et sympathique.');
        $manager->persist($r1);
        $manager->persist($r2);
        $manager->persist($r3);

        $users['salma']->setAverageRating('5.00')->setRatingsCount(2);
        $users['omar']->setAverageRating('5.00')->setRatingsCount(1);

        // Second completed trip where Nadia hasn't reviewed Karim yet (so user can test review form!)
        $pastDay2 = (new \DateTimeImmutable('-2 days'))->setTime(10, 0);
        $completedTrip2 = $this->buildTrip(
            $manager,
            $users['karim'],
            $vehicles['peugeot'],
            4,
            240.0,
            165,
            110,
            'Casablanca vers Marrakech par l\'autoroute.',
            [
                [$cities['casablanca'], 'Gare Casa-Voyageurs, Casablanca', $pastDay2, 0.0, 0, 0],
                [$cities['marrakech'], 'Gare ONCF Guéliz, Marrakech', $pastDay2->modify('+165 minutes'), 240.0, 165, 110],
            ],
            TripStatus::COMPLETED
        );
        $stopsC2 = $completedTrip2->getStops()->getValues();
        $this->createBooking(
            $manager,
            'COV-DEMO-0903',
            $completedTrip2,
            $users['nadia'],
            $stopsC2[0],
            $stopsC2[1],
            1,
            BookingStatus::COMPLETED
        );

        // Cancelled trip example
        $futureCancel = (new \DateTimeImmutable('+6 days'))->setTime(15, 0);
        $cancelledTrip = $this->buildTrip(
            $manager,
            $users['karim'],
            $vehicles['peugeot'],
            4,
            175.0,
            165,
            80,
            'Annulé pour imprévu professionnel.',
            [
                [$cities['agadir'], 'Gare Routière Agadir', $futureCancel, 0.0, 0, 0],
                [$cities['essaouira'], 'Place Moulay Hassan, Essaouira', $futureCancel->modify('+165 minutes'), 175.0, 165, 80],
            ],
            TripStatus::CANCELLED
        );
        $cancelledTrip
            ->setCancelledAt(new \DateTimeImmutable('-1 day'))
            ->setCancellationReason('Déplacement reporté par le conducteur');
        $users['karim']->incrementDriverCancellationsCount();

        $stopsCancelled = $cancelledTrip->getStops()->getValues();
        $cb = $this->createBooking(
            $manager,
            'COV-DEMO-0999',
            $cancelledTrip,
            $users['omar'],
            $stopsCancelled[0],
            $stopsCancelled[1],
            1,
            BookingStatus::CANCELLED_BY_DRIVER
        );
        $cb->setPaymentStatus(PaymentStatus::REFUNDED_FULL)
            ->setRefundAmountMad(80)
            ->setCancelledAt(new \DateTimeImmutable('-1 day'))
            ->setCancellationReason('Trajet annulé par le conducteur (remboursement intégral)');
    }

    /**
     * @param list<array{0: City, 1: string, 2: \DateTimeImmutable, 3: float, 4: int, 5: int}> $stopSpecs
     */
    private function buildTrip(
        ObjectManager $manager,
        User $driver,
        Vehicle $vehicle,
        int $seats,
        float $distanceKm,
        int $durationMin,
        int $suggestedPrice,
        string $notes,
        array $stopSpecs,
        TripStatus $status = TripStatus::PUBLISHED,
    ): Trip {
        $coords = [];
        foreach ($stopSpecs as $spec) {
            $coords[] = [$spec[0]->getLongitude(), $spec[0]->getLatitude()];
        }

        $trip = (new Trip())
            ->setDriver($driver)
            ->setVehicle($vehicle)
            ->setStatus($status)
            ->setTotalSeats($seats)
            ->setTotalDistanceKm($distanceKm)
            ->setTotalDurationMinutes($durationMin)
            ->setSuggestedTotalPriceMad($suggestedPrice)
            ->setNotes($notes)
            ->setRouteGeometry([
                'type' => 'LineString',
                'coordinates' => $coords,
            ]);

        foreach ($stopSpecs as $order => [$city, $meeting, $time, $km, $min, $price]) {
            $stop = (new TripStop())
                ->setCity($city)
                ->setStopOrder($order)
                ->setMeetingPoint($meeting)
                ->setDepartureAt($time)
                ->setDistanceFromOriginKm($km)
                ->setDurationFromOriginMinutes($min)
                ->setCumulativePriceMad($price);
            $trip->addStop($stop);
        }

        $manager->persist($trip);

        return $trip;
    }

    private function createBooking(
        ObjectManager $manager,
        string $reference,
        Trip $trip,
        User $passenger,
        TripStop $from,
        TripStop $to,
        int $seats,
        BookingStatus $status = BookingStatus::CONFIRMED,
    ): Booking {
        $unitPrice = max(0, $to->getCumulativePriceMad() - $from->getCumulativePriceMad());
        $booking = (new Booking())
            ->setReference($reference)
            ->setTrip($trip)
            ->setPassenger($passenger)
            ->setDepartureStop($from)
            ->setArrivalStop($to)
            ->setSeatsBooked($seats)
            ->setUnitPriceMad($unitPrice)
            ->setTotalPriceMad($unitPrice * $seats)
            ->setStatus($status)
            ->setPaymentStatus(PaymentStatus::PAID_SIMULATED);

        $manager->persist($booking);

        return $booking;
    }

    /**
     * @param array<string, City> $cities
     * @param array<string, User> $users
     */
    private function createTripRequests(ObjectManager $manager, array $cities, array $users): void
    {
        $req1 = (new TripRequest())
            ->setPassenger($users['nadia'])
            ->setDepartureCity($cities['casablanca'])
            ->setArrivalCity($cities['agadir'])
            ->setDepartureMeetingPoint('Gare Casa-Voyageurs')
            ->setArrivalMeetingPoint('Technopark Agadir')
            ->setDesiredDepartureAt((new \DateTimeImmutable('+3 days'))->setTime(7, 30))
            ->setSeatsRequested(1)
            ->setMaxPriceMad(220)
            ->setNotes('1 valise cabine, flexible à ±30 min.')
            ->setStatus(TripRequestStatus::OPEN);

        $req2 = (new TripRequest())
            ->setPassenger($users['omar'])
            ->setDepartureCity($cities['agadir'])
            ->setArrivalCity($cities['fes'])
            ->setDepartureMeetingPoint('Place El Amal, Agadir')
            ->setArrivalMeetingPoint('Gare ONCF Fès')
            ->setDesiredDepartureAt((new \DateTimeImmutable('+5 days'))->setTime(8, 0))
            ->setSeatsRequested(2)
            ->setMaxPriceMad(300)
            ->setNotes('Voyage à deux étudiants.')
            ->setStatus(TripRequestStatus::OPEN);

        $manager->persist($req1);
        $manager->persist($req2);
    }
}
