<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\City;
use App\Entity\Trip;
use App\Entity\User;
use App\Enum\TripStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Trip>
 */
class TripRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Trip::class);
    }

    /**
     * Find published trips that pass through departure city before arrival city.
     * Filtering by date is applied on departureStop.departureAt (day window or >= now if omitted).
     *
     * @return list<Trip>
     */
    public function searchCandidateTrips(?City $from, ?City $to, ?\DateTimeInterface $date = null): array
    {
        $qb = $this->createQueryBuilder('t')
            ->innerJoin('t.driver', 'd')->addSelect('d')
            ->innerJoin('t.vehicle', 'v')->addSelect('v')
            ->innerJoin('t.stops', 'allStops')->addSelect('allStops')
            ->innerJoin('allStops.city', 'allCities')->addSelect('allCities')
            ->andWhere('t.status = :status')
            ->setParameter('status', TripStatus::PUBLISHED);

        if ($from !== null && $to !== null) {
            $qb->innerJoin('t.stops', 'sFrom')
                ->innerJoin('t.stops', 'sTo')
                ->andWhere('sFrom.city = :fromCity')
                ->andWhere('sTo.city = :toCity')
                ->andWhere('sFrom.stopOrder < sTo.stopOrder')
                ->setParameter('fromCity', $from)
                ->setParameter('toCity', $to);

            if ($date !== null) {
                $dayStart = \DateTimeImmutable::createFromInterface($date)->setTime(0, 0, 0);
                $dayEnd = $dayStart->modify('+1 day');
                $qb->andWhere('sFrom.departureAt >= :dayStart')
                    ->andWhere('sFrom.departureAt < :dayEnd')
                    ->setParameter('dayStart', $dayStart)
                    ->setParameter('dayEnd', $dayEnd);
            } else {
                $qb->andWhere('sFrom.departureAt >= :now')
                    ->setParameter('now', new \DateTimeImmutable('-2 hours'));
            }

            $qb->orderBy('sFrom.departureAt', 'ASC')
                ->addOrderBy('allStops.stopOrder', 'ASC');
        } else {
            $qb->innerJoin('t.stops', 'originStop', 'WITH', 'originStop.stopOrder = 0')
                ->andWhere('originStop.departureAt >= :now')
                ->setParameter('now', new \DateTimeImmutable('-2 hours'))
                ->orderBy('originStop.departureAt', 'ASC')
                ->addOrderBy('allStops.stopOrder', 'ASC');

            if ($from !== null) {
                $qb->innerJoin('t.stops', 'sFrom')
                    ->andWhere('sFrom.city = :fromCity')
                    ->setParameter('fromCity', $from);
            }

            if ($to !== null) {
                $qb->innerJoin('t.stops', 'sTo')
                    ->andWhere('sTo.city = :toCity')
                    ->andWhere('sTo.stopOrder > 0')
                    ->setParameter('toCity', $to);
            }

            if ($date !== null) {
                $dayStart = \DateTimeImmutable::createFromInterface($date)->setTime(0, 0, 0);
                $dayEnd = $dayStart->modify('+1 day');
                $qb->andWhere('originStop.departureAt >= :dayStart')
                    ->andWhere('originStop.departureAt < :dayEnd')
                    ->setParameter('dayStart', $dayStart)
                    ->setParameter('dayEnd', $dayEnd);
            }
        }

        return $qb->getQuery()->getResult();
    }

    /** @return list<Trip> */
    public function findUpcomingHighlights(int $limit = 6): array
    {
        // Step 1: fetch limited trip IDs first so LIMIT never truncates joined TripStop rows.
        $idRows = $this->createQueryBuilder('t')
            ->select('t.id')
            ->innerJoin('t.stops', 'originStop', 'WITH', 'originStop.stopOrder = 0')
            ->andWhere('t.status = :status')
            ->andWhere('originStop.departureAt >= :now')
            ->setParameter('status', TripStatus::PUBLISHED)
            ->setParameter('now', new \DateTimeImmutable())
            ->orderBy('originStop.departureAt', 'ASC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getScalarResult();

        $ids = array_map(static fn (array $row): int => (int) $row['id'], $idRows);
        if ($ids === []) {
            return [];
        }

        return $this->createQueryBuilder('t')
            ->innerJoin('t.driver', 'd')->addSelect('d')
            ->innerJoin('t.vehicle', 'v')->addSelect('v')
            ->innerJoin('t.stops', 's')->addSelect('s')
            ->innerJoin('s.city', 'c')->addSelect('c')
            ->innerJoin('t.stops', 'originStop', 'WITH', 'originStop.stopOrder = 0')
            ->andWhere('t.id IN (:ids)')
            ->setParameter('ids', $ids)
            ->orderBy('originStop.departureAt', 'ASC')
            ->addOrderBy('s.stopOrder', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /** @return list<Trip> */
    public function findByDriver(User $driver): array
    {
        return $this->createQueryBuilder('t')
            ->leftJoin('t.stops', 's')->addSelect('s')
            ->leftJoin('s.city', 'c')->addSelect('c')
            ->leftJoin('t.vehicle', 'v')->addSelect('v')
            ->andWhere('t.driver = :driver')
            ->setParameter('driver', $driver)
            ->orderBy('t.createdAt', 'DESC')
            ->addOrderBy('s.stopOrder', 'ASC')
            ->getQuery()
            ->getResult();
    }
}
