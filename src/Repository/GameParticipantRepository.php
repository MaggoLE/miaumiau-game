<?php

namespace App\Repository;

use App\Entity\GameParticipant;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<GameParticipant>
 */
class GameParticipantRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, GameParticipant::class);
    }

    /**
     * @return list<GameParticipant> the seats of the user with their games, newest game first
     */
    public function findLatestOf(User $user, int $limit): array
    {
        // No fetch join of the other seats: a limit with a joined collection would count rows, not games.
        return $this->createQueryBuilder('p')
            ->addSelect('g')
            ->join('p.game', 'g')
            ->where('p.user = :user')
            ->setParameter('user', $user->getId(), 'uuid')
            ->orderBy('g.createdAt', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    /**
     * Counts over the games of the user. Only finished games have a result.
     *
     * @return array{games: int, finished: int, won: int, averagePenaltyPoints: float|null}
     */
    public function statisticsOf(User $user): array
    {
        $row = $this->createQueryBuilder('p')
            ->select(
                'COUNT(p.id) AS games',
                'COUNT(p.won) AS finished',
                'SUM(CASE WHEN p.won = true THEN 1 ELSE 0 END) AS won',
                'AVG(p.penaltyPoints) AS averagePenaltyPoints',
            )
            ->where('p.user = :user')
            ->setParameter('user', $user->getId(), 'uuid')
            ->getQuery()
            ->getSingleResult();

        return [
            'games' => (int) $row['games'],
            'finished' => (int) $row['finished'],
            'won' => (int) $row['won'],
            'averagePenaltyPoints' => null === $row['averagePenaltyPoints'] ? null : (float) $row['averagePenaltyPoints'],
        ];
    }
}
