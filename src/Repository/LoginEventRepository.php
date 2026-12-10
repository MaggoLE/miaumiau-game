<?php

namespace App\Repository;

use App\Entity\LoginEvent;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<LoginEvent>
 */
class LoginEventRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, LoginEvent::class);
    }

    /**
     * @return list<LoginEvent>
     */
    public function findLatestOf(User $user, int $limit): array
    {
        return $this->findBy(['user' => $user], ['occurredAt' => 'DESC', 'id' => 'DESC'], $limit);
    }

    /**
     * @return int the number of deleted entries
     */
    public function deleteOlderThan(\DateTimeImmutable $limit): int
    {
        return $this->createQueryBuilder('e')
            ->delete()
            ->where('e.occurredAt < :limit')
            ->setParameter('limit', $limit)
            ->getQuery()
            ->execute();
    }
}
