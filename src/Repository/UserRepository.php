<?php

namespace App\Repository;

use App\Entity\GameParticipant;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Security\Core\Exception\UnsupportedUserException;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\PasswordUpgraderInterface;

/**
 * @extends ServiceEntityRepository<User>
 */
class UserRepository extends ServiceEntityRepository implements PasswordUpgraderInterface
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, User::class);
    }

    public function findOneByEmail(string $email): ?User
    {
        return $this->findOneBy(['email' => mb_strtolower(trim($email))]);
    }

    /**
     * The players that the lobby lists: verified, not blocked, and with the online status turned on.
     *
     * @return list<User>
     */
    public function findForPresenceList(): array
    {
        return $this->createQueryBuilder('u')
            ->andWhere('u.verified = true')
            ->andWhere('u.disabled = false')
            ->andWhere('u.showPresence = true')
            ->orderBy('u.playerNameCanonical')
            ->getQuery()
            ->getResult();
    }

    /**
     * The admins that can log in: verified and not blocked.
     *
     * @return list<User>
     */
    public function findActiveAdmins(): array
    {
        // The roles are JSON. LIKE finds the candidates, isAdmin() confirms them.
        $candidates = $this->createQueryBuilder('u')
            ->andWhere('u.roles LIKE :role')
            ->andWhere('u.verified = true')
            ->andWhere('u.disabled = false')
            ->setParameter('role', '%'.User::ROLE_ADMIN.'%')
            ->orderBy('u.playerNameCanonical')
            ->getQuery()
            ->getResult();

        return array_values(array_filter($candidates, static fn (User $user): bool => $user->isAdmin()));
    }

    public function isPlayerNameTaken(string $playerName): bool
    {
        $canonical = User::canonicalName($playerName);

        return $canonical === User::canonicalName(User::DELETED_PLAYER_NAME)
            || null !== $this->findOneBy(['playerNameCanonical' => $canonical]);
    }

    /**
     * Users whose player name or email address contains the search text, with their number of games.
     *
     * @return array{users: list<array{user: User, games: int}>, total: int}
     */
    public function search(string $text, int $page, int $perPage): array
    {
        $query = $this->createQueryBuilder('u');
        if ('' !== $text) {
            $query->where('u.playerNameCanonical LIKE :text OR u.email LIKE :text')
                ->setParameter('text', '%'.addcslashes(mb_strtolower($text), '%_\\').'%');
        }
        $total = (int) (clone $query)->select('COUNT(u.id)')->getQuery()->getSingleScalarResult();

        $rows = $query
            ->select('u AS user', 'COUNT(p.id) AS games')
            ->leftJoin(GameParticipant::class, 'p', 'WITH', 'p.user = u')
            ->groupBy('u.id')
            ->orderBy('u.createdAt', 'DESC')
            ->setFirstResult(($page - 1) * $perPage)
            ->setMaxResults($perPage)
            ->getQuery()
            ->getResult();

        return [
            'users' => array_map(static fn (array $row): array => ['user' => $row['user'], 'games' => (int) $row['games']], $rows),
            'total' => $total,
        ];
    }

    public function upgradePassword(PasswordAuthenticatedUserInterface $user, string $newHashedPassword): void
    {
        if (!$user instanceof User) {
            throw new UnsupportedUserException(\sprintf('Instances of "%s" are not supported.', $user::class));
        }

        $user->setPassword($newHashedPassword);
        $this->getEntityManager()->flush();
    }
}
