<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\TripRequest;
use App\Entity\User;
use App\Enum\TripRequestStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<TripRequest>
 */
class TripRequestRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, TripRequest::class);
    }

    /** @return list<TripRequest> */
    public function findByPassenger(User $passenger): array
    {
        return $this->createQueryBuilder('r')
            ->innerJoin('r.departureCity', 'dc')->addSelect('dc')
            ->innerJoin('r.arrivalCity', 'ac')->addSelect('ac')
            ->leftJoin('r.acceptedByDriver', 'd')->addSelect('d')
            ->leftJoin('r.createdTrip', 't')->addSelect('t')
            ->andWhere('r.passenger = :passenger')
            ->setParameter('passenger', $passenger)
            ->orderBy('r.createdAt', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /** @return list<TripRequest> */
    public function findOpenRequests(): array
    {
        return $this->createQueryBuilder('r')
            ->innerJoin('r.passenger', 'p')->addSelect('p')
            ->innerJoin('r.departureCity', 'dc')->addSelect('dc')
            ->innerJoin('r.arrivalCity', 'ac')->addSelect('ac')
            ->andWhere('r.status = :status')
            ->andWhere('r.desiredDepartureAt >= :now')
            ->setParameter('status', TripRequestStatus::OPEN)
            ->setParameter('now', new \DateTimeImmutable('-1 hour'))
            ->orderBy('r.desiredDepartureAt', 'ASC')
            ->getQuery()
            ->getResult();
    }
}
