<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\BodyMeasurement;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<BodyMeasurement>
 */
class BodyMeasurementRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, BodyMeasurement::class);
    }

    /**
     * @return BodyMeasurement[]
     */
    public function findByUserBetweenDates(User $user, \DateTimeImmutable $from, \DateTimeImmutable $to): array
    {
        return $this->createQueryBuilder('b')
            ->andWhere('b.user = :user')
            ->andWhere('b.measuredAt BETWEEN :from AND :to')
            ->setParameter('user', $user)
            ->setParameter('from', $from)
            ->setParameter('to', $to)
            ->orderBy('b.measuredAt', 'ASC')
            ->addOrderBy('b.id', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * @return list<string>
     */
    public function findDistinctActivityDatesByUser(User $user): array
    {
        $rows = $this->createQueryBuilder('b')
            ->select('DISTINCT b.measuredAt AS activityDate')
            ->andWhere('b.user = :user')
            ->setParameter('user', $user)
            ->getQuery()
            ->getScalarResult();

        return array_values(array_map(
            static fn (array $row): string => $row['activityDate'] instanceof \DateTimeInterface
                ? $row['activityDate']->format('Y-m-d')
                : substr((string) $row['activityDate'], 0, 10),
            $rows,
        ));
    }
}
