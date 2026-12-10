<?php

namespace App\Game\Round;

use App\Game\Card\Card;
use App\Game\Card\Rank;
use App\Game\Card\Suit;

/**
 * One or two cards a player puts on the discard pile in one turn.
 */
final readonly class Play
{
    /**
     * @param list<Card>  $cards
     * @param string|null $playerId Null for the start card (SETUP-04)
     */
    public function __construct(
        public ?string $playerId,
        public array $cards,
        public ?Suit $wish = null,
        public Call $call = Call::None,
    ) {
        if ([] === $cards) {
            throw new \InvalidArgumentException('A play needs at least one card.');
        }
    }

    public static function startCard(Card $card): self
    {
        return new self(null, [$card]);
    }

    public function first(): Card
    {
        return $this->cards[0];
    }

    public function count(): int
    {
        return \count($this->cards);
    }

    public function countOf(Rank $rank): int
    {
        return \count(array_filter($this->cards, static fn (Card $card): bool => $card->is($rank)));
    }

    public function consistsOnlyOf(Rank $rank): bool
    {
        return $this->countOf($rank) === $this->count();
    }
}
