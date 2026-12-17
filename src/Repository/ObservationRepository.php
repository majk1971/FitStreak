<?php

namespace App\Repository;

use App\Entity\Observation;
use App\Entity\User;
use App\Entity\Variable;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Observation>
 */
class ObservationRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Observation::class);
    }

    /**
     * @return Observation[]
     */
    public function findByVariableBetweenDates(
        Variable $variable,
        ?\DateTimeImmutable $from = null,
        ?\DateTimeImmutable $to = null,
    ): array {
        $qb = $this->createQueryBuilder('o')
            ->andWhere('o.variable = :variable')
            ->setParameter('variable', $variable)
            ->orderBy('o.observedAt', 'DESC')
            ->addOrderBy('o.id', 'DESC');

        if ($from !== null) {
            $qb->andWhere('o.observedAt >= :from')
                ->setParameter('from', $from, Types::DATE_IMMUTABLE);
        }

        if ($to !== null) {
            $qb->andWhere('o.observedAt <= :to')
                ->setParameter('to', $to, Types::DATE_IMMUTABLE);
        }

        return $qb->getQuery()->getResult();
    }

    /**
     * @return list<string>
     */
    public function findDistinctActivityDatesByUser(User $user): array
    {
        $rows = $this->createQueryBuilder('o')
            ->select('DISTINCT o.observedAt AS activityDate')
            ->join('o.variable', 'v')
            ->andWhere('v.user = :user')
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

//    /**
//     * @return Observation[] Returns an array of Observation objects
//     */
//    public function findByExampleField($value): array
//    {
//        return $this->createQueryBuilder('o')
//            ->andWhere('o.exampleField = :val')
//            ->setParameter('val', $value)
//            ->orderBy('o.id', 'ASC')
//            ->setMaxResults(10)
//            ->getQuery()
//            ->getResult()
//        ;
//    }

//    public function findOneBySomeField($value): ?Observation
//    {
//        return $this->createQueryBuilder('o')
//            ->andWhere('o.exampleField = :val')
//            ->setParameter('val', $value)
//            ->getQuery()
//            ->getOneOrNullResult()
//        ;
//    }
}
