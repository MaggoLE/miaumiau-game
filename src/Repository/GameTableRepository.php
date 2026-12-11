<?php

namespace App\Repository;

use App\Entity\Game;
use App\Entity\GameTable;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<GameTable>
 */
class GameTableRepository extends ServiceEntityRepository
{
    /** A waiting table without a change for this time is no longer listed. */
    public const string LIST_LIFETIME = '-1 hour';

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, GameTable::class);
    }

    /**
     * Public tables that wait for players, newest first.
     *
     * @return list<GameTable>
     */
    public function findOpen(\DateTimeImmutable $now): array
    {
        return $this->createQueryBuilder('t')
            ->where('t.status = :waiting')
            ->andWhere('t.public = true')
            ->andWhere('t.updatedAt >= :since')
            ->setParameter('waiting', GameTable::WAITING)
            ->setParameter('since', $now->modify(self::LIST_LIFETIME))
            ->orderBy('t.updatedAt', 'DESC')
            ->setMaxResults(50)
            ->getQuery()
            ->getResult();
    }

    public function findOneByGame(Game $game): ?GameTable
    {
        return $this->findOneBy(['game' => $game]);
    }
}
