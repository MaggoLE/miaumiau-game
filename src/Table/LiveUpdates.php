<?php

namespace App\Table;

use App\Entity\Game;
use App\Entity\GameTable;
use Psr\Log\LoggerInterface;
use Symfony\Component\Mercure\Exception\ExceptionInterface;
use Symfony\Component\Mercure\HubInterface;
use Symfony\Component\Mercure\Update;
use Symfony\UX\Turbo\Helper\TurboStream;

/**
 * Tells the browsers over Mercure that a page changed. A "refresh" stream makes each browser load the
 * page again, so each viewer gets the view of the own seat.
 *
 * A failed publication must not undo a move: the players then see the change with the next page load.
 */
final readonly class LiveUpdates
{
    public function __construct(
        private HubInterface $hub,
        private LoggerInterface $logger,
    ) {
    }

    public function tableChanged(GameTable $table): void
    {
        $this->refresh(TableTopics::waitingTable($table));
        if ($table->isPublic()) {
            $this->refresh(TableTopics::lobby());
        }
    }

    /**
     * Everybody at the game table loads the page again, for example to see that a new match is open.
     */
    public function gameChanged(Game $game): void
    {
        $this->refresh(TableTopics::table($game));
    }

    private function refresh(string $topic): void
    {
        try {
            $this->hub->publish(new Update($topic, TurboStream::refresh(), private: true));
        } catch (ExceptionInterface $e) {
            $this->logger->warning('Mercure update to {topic} failed: {message}', ['topic' => $topic, 'message' => $e->getMessage(), 'exception' => $e]);
        }
    }
}
