<?php

namespace App\Command;

use App\Account\AvatarImageStorage;
use App\Entity\User;
use App\Repository\GameRepository;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\When;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Test accounts for browser checks in the dev environment. The command does not exist in other environments.
 * The password goes to a file, not to the output, so it does not end up in a log or a chat.
 */
#[When(env: 'dev')]
#[AsCommand(name: 'app:dev:test-user', description: 'Creates or deletes a confirmed test account (dev only)')]
final readonly class DevTestUserCommand
{
    public const string PASSWORD_FILE = 'var/test-user.txt';

    public function __construct(
        private UserRepository $users,
        private GameRepository $games,
        private EntityManagerInterface $entityManager,
        private UserPasswordHasherInterface $hasher,
        private AvatarImageStorage $images,
        private ClockInterface $clock,
        #[Autowire(param: 'kernel.project_dir')]
        private string $projectDir,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Argument('"create" or "delete"', suggestedValues: ['create', 'delete'])] string $action,
        #[Argument('Email address of the test account')] string $email,
        #[Option('Player name, by default the part of the address before the @')] ?string $name = null,
        #[Option('Make the account an admin')] bool $admin = false,
        #[Option('Allow the upload of an avatar image')] bool $uploads = false,
    ): int {
        return match ($action) {
            'create' => $this->create($io, $email, $name, $admin, $uploads),
            'delete' => $this->delete($io, $email),
            default => $this->invalid($io),
        };
    }

    private function create(SymfonyStyle $io, string $email, ?string $name, bool $admin, bool $uploads): int
    {
        if (null !== $this->users->findOneByEmail($email)) {
            $io->error(\sprintf('There is already a user with the email address "%s".', $email));

            return Command::FAILURE;
        }

        $password = 'Test-'.bin2hex(random_bytes(8));
        $user = new User($this->clock->now());
        $user->setEmail($email);
        $user->setPlayerName($name ?? ucfirst(strstr($email, '@', true) ?: $email));
        $user->setPassword($this->hasher->hashPassword($user, $password));
        $user->markVerified();
        $user->setAdmin($admin);
        $user->setAvatarUploadAllowed($uploads);
        $this->entityManager->persist($user);
        $this->entityManager->flush();

        $file = $this->projectDir.'/'.self::PASSWORD_FILE;
        file_put_contents($file, $email."\n".$password."\n");
        chmod($file, 0o600);
        $io->success(\sprintf('Test account "%s" (%s) created%s. The password is in %s.', $user->getPlayerName(), $email, $admin ? ' as admin' : '', self::PASSWORD_FILE));

        return Command::SUCCESS;
    }

    /**
     * Deletes the account with its games, login log and image. Real users keep their games when they delete
     * their account, but test games are only noise.
     */
    private function delete(SymfonyStyle $io, string $email): int
    {
        $user = $this->users->findOneByEmail($email);
        if (null === $user) {
            $io->warning(\sprintf('There is no user with the email address "%s".', $email));

            return Command::SUCCESS;
        }

        $games = $this->games->findAllOf($user);
        foreach ($games as $game) {
            $this->entityManager->remove($game);
        }
        $image = $user->getAvatarImage();
        $this->entityManager->remove($user);
        $this->entityManager->flush();
        $this->images->delete($image);
        $io->success(\sprintf('Test account %s deleted, with %d games.', $email, \count($games)));

        return Command::SUCCESS;
    }

    private function invalid(SymfonyStyle $io): int
    {
        $io->error('The action must be "create" or "delete".');

        return Command::INVALID;
    }
}
