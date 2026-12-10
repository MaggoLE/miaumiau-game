<?php

namespace App\Game\Round;

use App\Game\Card\Card;
use App\Game\Card\Suit;

/**
 * The complete state of one round. It holds data only: the rules live in Round and the rule classes.
 *
 * The last element of $drawPile and $discardPile is the top card.
 */
final class RoundState
{
    /**
     * @param list<PlayerState> $players     in seating order, clockwise
     * @param list<Card>        $drawPile
     * @param list<Card>        $discardPile
     * @param array<string, int> $skips       turns each player still has to skip (SKIP-02)
     * @param bool               $startWishPending the first player still has to wish a suit (JACK-05)
     */
    public function __construct(
        public array $players,
        public array $drawPile,
        public array $discardPile,
        public int $current = 0,
        public Direction $direction = Direction::Clockwise,
        public int $pendingDraw = 0,
        public ?Suit $wish = null,
        public ?RoundResult $result = null,
        public int $zeroSequence = 0,
        public array $skips = [],
        public bool $startWishPending = false,
    ) {
    }

    public function topCard(): Card
    {
        return $this->discardPile[array_key_last($this->discardPile)] ?? throw new \LogicException('The discard pile is empty.');
    }

    public function currentPlayer(): PlayerState
    {
        return $this->players[$this->current];
    }

    public function player(string $id): PlayerState
    {
        foreach ($this->players as $player) {
            if ($player->id === $id) {
                return $player;
            }
        }

        throw new \InvalidArgumentException(\sprintf('Unknown player "%s".', $id));
    }

    public function indexOf(string $playerId): int
    {
        foreach ($this->players as $index => $player) {
            if ($player->id === $playerId) {
                return $index;
            }
        }

        throw new \InvalidArgumentException(\sprintf('Unknown player "%s".', $playerId));
    }

    /**
     * @return list<PlayerState>
     */
    public function activePlayers(): array
    {
        return array_values(array_filter($this->players, static fn (PlayerState $player): bool => $player->active));
    }

    public function isChainOpen(): bool
    {
        return $this->pendingDraw > 0;
    }

    public function isFinished(): bool
    {
        return null !== $this->result;
    }
}
