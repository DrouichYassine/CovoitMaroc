<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\City;
use App\Entity\Trip;
use App\Entity\TripStop;
use App\Entity\User;
use App\Entity\Vehicle;
use App\Enum\TripStatus;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

abstract class DatabaseTestCase extends WebTestCase
{
    protected EntityManagerInterface $em;
    protected KernelBrowser $client;

    protected function setUp(): void
    {
        parent::setUp();
        $this->client = static::createClient();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
        $this->truncateAllTables();
    }

    protected function truncateAllTables(): void
    {
        $conn = $this->em->getConnection();
        $conn->executeStatement('SET FOREIGN_KEY_CHECKS=0');
        foreach (['review', 'booking', 'trip_request', 'trip_stop', 'trip', 'vehicle', 'city', '`user`'] as $table) {
            $conn->executeStatement('DELETE FROM ' . $table);
        }
        $conn->executeStatement('SET FOREIGN_KEY_CHECKS=1');
        $this->em->clear();
    }

    protected function createUser(string $email, string $firstName, string $lastName, array $roles = ['ROLE_USER']): User
    {
        /** @var UserPasswordHasherInterface $hasher */
        $hasher = static::getContainer()->get(UserPasswordHasherInterface::class);
        $user = (new User())
            ->setEmail($email)
            ->setFirstName($firstName)
            ->setLastName($lastName)
            ->setRoles($roles);
        $user->setPassword($hasher->hashPassword($user, 'Test1234!'));
        $this->em->persist($user);
        $this->em->flush();

        return $user;
    }

    protected function createCity(string $name, string $slug, float $lat, float $lon): City
    {
        $city = (new City())
            ->setName($name)
            ->setSlug($slug)
            ->setRegion('Maroc')
            ->setLatitude($lat)
            ->setLongitude($lon);
        $this->em->persist($city);
        $this->em->flush();

        return $city;
    }

    protected function createVehicle(User $owner, int $seats = 3): Vehicle
    {
        $vehicle = (new Vehicle())
            ->setOwner($owner)
            ->setBrand('Dacia')
            ->setModel('Sandero')
            ->setColor('Gris')
            ->setPlateNumber('111-A-33')
            ->setTotalSeats($seats);
        $this->em->persist($vehicle);
        $this->em->flush();

        return $vehicle;
    }

    /**
     * @param list<array{0: City, 1: \DateTimeImmutable, 2: int}> $stopSpecs
     */
    protected function createMultiStopTrip(User $driver, Vehicle $vehicle, array $stopSpecs, int $seats = 3): Trip
    {
        $trip = (new Trip())
            ->setDriver($driver)
            ->setVehicle($vehicle)
            ->setStatus(TripStatus::PUBLISHED)
            ->setTotalSeats($seats)
            ->setTotalDistanceKm(350.0)
            ->setTotalDurationMinutes(300)
            ->setSuggestedTotalPriceMad($stopSpecs[count($stopSpecs) - 1][2]);

        foreach ($stopSpecs as $order => [$city, $time, $price]) {
            $stop = (new TripStop())
                ->setCity($city)
                ->setStopOrder($order)
                ->setMeetingPoint('Point ' . $city->getName())
                ->setDepartureAt($time)
                ->setDistanceFromOriginKm($order * 100.0)
                ->setDurationFromOriginMinutes($order * 90)
                ->setCumulativePriceMad($price);
            $trip->addStop($stop);
        }

        $this->em->persist($trip);
        $this->em->flush();

        return $trip;
    }
}
