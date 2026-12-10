<?php

namespace App\Repository;

use App\Entity\Game;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Game>
 */
class GameRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Game::class);
    }

    /**
     * @return list<Game> all games of the user
     */
    public function findAllOf(User $user): array
    {
        return $this->createQueryBuilder('g')
            ->join('g.participants', 'p')
            ->where('p.user = :user')
            ->setParameter('user', $user->getId(), 'uuid')
            ->getQuery()
            ->getResult();
    }

    /**
     * @return list<Game> the games of the user that are not over yet
     */
    public function findRunningOf(User $user): array
    {
        return $this->createQueryBuilder('g')
            ->join('g.participants', 'p')
            ->where('p.user = :user')
            ->andWhere('g.finishedAt IS NULL')
            ->setParameter('user', $user->getId(), 'uuid')
            ->getQuery()
            ->getResult();
    }
}
