<?php

namespace App\Repository;

use App\Entity\Game;
use App\Entity\GameTable;
use App\Entity\User;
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

    /**
     * Tables that wait for players and have a seat of the user.
     *
     * @return list<GameTable>
     */
    public function findWaitingOf(User $user): array
    {
        // The seats are JSON. LIKE finds the candidates, seatOfUser() confirms them.
        $candidates = $this->createQueryBuilder('t')
            ->where('t.status = :waiting')
            ->andWhere('t.seats LIKE :user')
            ->setParameter('waiting', GameTable::WAITING)
            ->setParameter('user', '%'.$user->getId()->toRfc4122().'%')
            ->getQuery()
            ->getResult();

        return array_values(array_filter($candidates, static fn (GameTable $table): bool => null !== $table->seatOfUser($user)));
    }

    public function findOneByGame(Game $game): ?GameTable
    {
        return $this->findOneBy(['game' => $game]);
    }
}
