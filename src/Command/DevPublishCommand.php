<?php

namespace App\Command;

use App\Entity\Game;
use App\Table\TableTopics;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\When;
use Symfony\Component\Mercure\HubInterface;
use Symfony\Component\Mercure\Update;
use Symfony\Component\Uid\Uuid;

/**
 * Checks the real-time connection: shows a notice at a table, in every browser that has the table open.
 */
#[When(env: 'dev')]
#[AsCommand(name: 'app:dev:publish', description: 'Sends a notice to the browsers at a table over Mercure (dev only)')]
final readonly class DevPublishCommand
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private HubInterface $hub,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Argument('ID of the game and the text, or only the text: then the notice goes to the newest game')] array $arguments = [],
        #[Option('ID of the game, by default the newest game')] ?string $game = null,
        #[Option('Send it only to this seat, for example p-1a2b3c4d5e6f or bot-1')] ?string $seat = null,
    ): int {
        if (\count($arguments) > 1 || (1 === \count($arguments) && Uuid::isValid($arguments[0]))) {
            $game ??= array_shift($arguments);
        }
        $message = $arguments[0] ?? 'Testnachricht über Mercure';
        if (null !== $game && !Uuid::isValid($game)) {
            $io->error(\sprintf('"%s" is not a game ID. The ID is the part of the table address after /spiel/.', $game));

            return Command::INVALID;
        }
        $entity = null === $game
            ? $this->entityManager->getRepository(Game::class)->findOneBy([], ['createdAt' => 'DESC'])
            : $this->entityManager->find(Game::class, $game);
        if (!$entity instanceof Game) {
            $io->error(null === $game ? 'There is no game yet.' : \sprintf('There is no game with the ID "%s".', $game));

            return Command::FAILURE;
        }

        $topic = null === $seat ? TableTopics::table($entity) : TableTopics::seat($entity, $seat);
        $html = \sprintf(
            '<turbo-stream action="append" target="live-notices"><template><p class="notice notice-info">%s</p></template></turbo-stream>',
            htmlspecialchars($message),
        );
        $id = $this->hub->publish(new Update($topic, $html, private: true));
        $io->success(\sprintf('Published to %s (update %s).', $topic, $id));
        $io->text(\sprintf('Table: /spiel/%s', $entity->getId()));

        return Command::SUCCESS;
    }
}
