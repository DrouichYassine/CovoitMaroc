<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Booking;
use App\Entity\Trip;
use App\Entity\User;
use App\Enum\BookingStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Booking>
 */
class BookingRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Booking::class);
    }

    /** @return list<Booking> */
    public function findActiveForTrip(Trip $trip): array
    {
        return $this->createQueryBuilder('b')
            ->innerJoin('b.departureStop', 'ds')->addSelect('ds')
            ->innerJoin('b.arrivalStop', 'asStop')->addSelect('asStop')
            ->andWhere('b.trip = :trip')
            ->andWhere('b.status IN (:statuses)')
            ->setParameter('trip', $trip)
            ->setParameter('statuses', [BookingStatus::CONFIRMED, BookingStatus::COMPLETED])
            ->getQuery()
            ->getResult();
    }

    /** @return list<Booking> */
    public function findByPassenger(User $passenger): array
    {
        return $this->createQueryBuilder('b')
            ->innerJoin('b.trip', 't')->addSelect('t')
            ->innerJoin('t.driver', 'd')->addSelect('d')
            ->innerJoin('b.departureStop', 'ds')->addSelect('ds')
            ->innerJoin('ds.city', 'dsc')->addSelect('dsc')
            ->innerJoin('b.arrivalStop', 'asStop')->addSelect('asStop')
            ->innerJoin('asStop.city', 'ascCity')->addSelect('ascCity')
            ->andWhere('b.passenger = :passenger')
            ->setParameter('passenger', $passenger)
            ->orderBy('b.bookedAt', 'DESC')
            ->getQuery()
            ->getResult();
    }
}
