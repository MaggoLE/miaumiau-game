<?php

namespace App\Game\Round;

use App\Game\Card\Card;

final class PlayerState
{
    /**
     * @param list<Card> $hand
     * @param int|null   $reachedZeroAt Order in which the player got rid of the last card while a draw chain
     *                                  was still open (END-02). Null when the player holds cards.
     */
    public function __construct(
        public readonly string $id,
        public array $hand,
        public bool $active = true,
        public ?int $reachedZeroAt = null,
    ) {
    }

    public function handSize(): int
    {
        return \count($this->hand);
    }

    public function hasEmptyHand(): bool
    {
        return [] === $this->hand;
    }

    /**
     * @param list<Card> $cards
     */
    public function holds(array $cards): bool
    {
        $hand = $this->hand;
        foreach ($cards as $card) {
            $index = self::indexOf($hand, $card);
            if (null === $index) {
                return false;
            }
            unset($hand[$index]);
        }

        return true;
    }

    /**
     * @param list<Card> $cards
     */
    public function remove(array $cards): void
    {
        foreach ($cards as $card) {
            $index = self::indexOf($this->hand, $card) ?? throw new \LogicException(\sprintf('Player "%s" does not hold %s.', $this->id, $card));
            unset($this->hand[$index]);
        }
        $this->hand = array_values($this->hand);
    }

    /**
     * @param list<Card> $cards
     */
    public function take(array $cards): void
    {
        if ([] === $cards) {
            return;
        }
        array_push($this->hand, ...$cards);
        $this->reachedZeroAt = null;
    }

    public function handPoints(): int
    {
        return array_sum(array_map(static fn (Card $card): int => $card->rank->penaltyPoints(), $this->hand));
    }

    /**
     * @param array<int, Card> $hand
     */
    private static function indexOf(array $hand, Card $card): ?int
    {
        foreach ($hand as $index => $held) {
            if ($held->equals($card)) {
                return $index;
            }
        }

        return null;
    }
}
