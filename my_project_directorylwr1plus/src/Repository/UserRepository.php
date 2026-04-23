<?php

namespace App\Repository;

use App\Entity\Order;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<User>
 */
class UserRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, User::class);
    }

    /**
     * @return array<int, array{
     *     id:int,
     *     email:string,
     *     totalOrders:string|int,
     *     totalAmount:string|int|float,
     *     avgAmount:string|int|float
     * }>
     */
    public function findActiveUsersWithPaidOrdersStats(
        ?\DateTimeImmutable $from = null,
        ?\DateTimeImmutable $to = null
    ): array {
        $qb = $this->createQueryBuilder('u')
            ->select('u.id AS id')
            ->addSelect('u.email AS email')
            ->addSelect('COUNT(o.id) AS totalOrders')
            ->addSelect('SUM(o.amount) AS totalAmount')
            ->addSelect('AVG(o.amount) AS avgAmount')
            ->innerJoin('u.orders', 'o', 'WITH', 'o.status = :paidStatus')
            ->where('u.isActive = :isActive')
            ->setParameter('paidStatus', Order::STATUS_PAID)
            ->setParameter('isActive', true)
            ->groupBy('u.id, u.email')
            ->having('SUM(o.amount) > :minTotal')
            ->setParameter('minTotal', 1000)
            ->orderBy('totalAmount', 'DESC');

        if ($from !== null) {
            $qb
                ->andWhere('o.createdAt >= :from')
                ->setParameter('from', $from);
        }

        if ($to !== null) {
            $qb
                ->andWhere('o.createdAt <= :to')
                ->setParameter('to', $to);
        }

        return $qb->getQuery()->getArrayResult();
    }
}
