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
     * The lobby loads again, for example when a player comes online.
     */
    public function lobbyChanged(): void
    {
        $this->refresh(TableTopics::lobby());
    }

    /**
     * Everybody at the game table loads the page again, for example after a move or to see that a new
     * match is open. Turbo ignores the refresh in the browser that sent the request with the given ID,
     * because that browser loads the page anyway.
     */
    public function gameChanged(Game $game, ?string $requestId = null): void
    {
        $this->refresh(TableTopics::table($game), $requestId);
    }

    private function refresh(string $topic, ?string $requestId = null): void
    {
        try {
            $this->hub->publish(new Update($topic, TurboStream::refresh($requestId), private: true));
        } catch (ExceptionInterface $e) {
            $this->logger->warning('Mercure update to {topic} failed: {message}', ['topic' => $topic, 'message' => $e->getMessage(), 'exception' => $e]);
        }
    }
}
