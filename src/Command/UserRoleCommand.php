<?php

namespace App\Command;

use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * The only way to make a user an admin: nobody can do it in the web interface.
 */
#[AsCommand(name: 'app:user:role', description: 'Puts a user into the group "admin" or "player"')]
final readonly class UserRoleCommand
{
    public function __construct(
        private UserRepository $users,
        private EntityManagerInterface $entityManager,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Argument('Email address of the user')] string $email,
        #[Argument('"admin" or "player"', suggestedValues: ['admin', 'player'])] string $group,
    ): int {
        if (!\in_array($group, ['admin', 'player'], true)) {
            $io->error('The group must be "admin" or "player".');

            return Command::INVALID;
        }

        $user = $this->users->findOneByEmail($email);
        if (null === $user) {
            $io->error(\sprintf('There is no user with the email address "%s".', $email));

            return Command::FAILURE;
        }

        $user->setAdmin('admin' === $group);
        $this->entityManager->flush();
        $io->success(\sprintf('%s is now in the group "%s".', $user->getPlayerName(), $group));

        return Command::SUCCESS;
    }
}
