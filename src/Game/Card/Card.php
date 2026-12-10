<?php

namespace App\Game\Card;

/**
 * Cards are compared by value. The two decks contain each card twice, and both copies are equal.
 *
 * Card codes are suit + rank, for example "H7" (Herz 7), "C10" (Kreuz 10), "DJ" (Karo Bube).
 */
final readonly class Card implements \Stringable
{
    public function __construct(
        public Suit $suit,
        public Rank $rank,
    ) {
    }

    public static function fromCode(string $code): self
    {
        $suit = Suit::tryFrom(substr($code, 0, 1));
        $rank = Rank::tryFrom(substr($code, 1));
        if (null === $suit || null === $rank) {
            throw new \InvalidArgumentException(\sprintf('"%s" is not a valid card code.', $code));
        }

        return new self($suit, $rank);
    }

    /**
     * @return list<self>
     */
    public static function listFromCodes(string ...$codes): array
    {
        return array_map(self::fromCode(...), array_values($codes));
    }

    public function code(): string
    {
        return $this->suit->value.$this->rank->value;
    }

    public function label(): string
    {
        return $this->suit->label().' '.$this->rank->label();
    }

    public function equals(self $other): bool
    {
        return $this->suit === $other->suit && $this->rank === $other->rank;
    }

    public function is(Rank $rank): bool
    {
        return $this->rank === $rank;
    }

    public function __toString(): string
    {
        return $this->code();
    }
}
