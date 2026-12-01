<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Review;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Review>
 */
class ReviewRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Review::class);
    }

    /** @return list<Review> */
    public function findReceivedByUser(User $user): array
    {
        return $this->createQueryBuilder('r')
            ->innerJoin('r.author', 'a')->addSelect('a')
            ->innerJoin('r.trip', 't')->addSelect('t')
            ->andWhere('r.target = :user')
            ->setParameter('user', $user)
            ->orderBy('r.createdAt', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /** @return array{avg: ?string, count: int} */
    public function computeStatsForUser(User $user): array
    {
        $row = $this->createQueryBuilder('r')
            ->select('AVG(r.rating) AS avgRating, COUNT(r.id) AS cnt')
            ->andWhere('r.target = :user')
            ->setParameter('user', $user)
            ->getQuery()
            ->getSingleResult();

        $count = (int) ($row['cnt'] ?? 0);
        $avg = $count > 0 && $row['avgRating'] !== null
            ? number_format((float) $row['avgRating'], 2, '.', '')
            : null;

        return ['avg' => $avg, 'count' => $count];
    }
}
