<?php

namespace App\Command;

use App\Repository\LoginEventRepository;
use Psr\Clock\ClockInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * The login log holds personal data (IP address, browser), so it is kept for a limited time only.
 */
#[AsCommand(name: 'app:login-log:prune', description: 'Deletes login log entries older than the given number of days')]
final readonly class PruneLoginLogCommand
{
    public function __construct(
        private LoginEventRepository $loginEvents,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(SymfonyStyle $io, #[Option('Keep the entries of this many days')] int $days = 90): int
    {
        if ($days < 1) {
            $io->error('The number of days must be at least 1.');

            return Command::INVALID;
        }

        $deleted = $this->loginEvents->deleteOlderThan($this->clock->now()->modify(\sprintf('-%d days', $days)));
        $io->success(\sprintf('Deleted %d login log entries older than %d days.', $deleted, $days));

        return Command::SUCCESS;
    }
}
