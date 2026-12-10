<?php

namespace App\Game\Card;

enum Rank: string
{
    case Seven = '7';
    case Eight = '8';
    case Nine = '9';
    case Ten = '10';
    case Jack = 'J';
    case Queen = 'Q';
    case King = 'K';
    case Ace = 'A';

    public function label(): string
    {
        return match ($this) {
            self::Jack => 'Bube',
            self::Queen => 'Dame',
            self::King => 'König',
            self::Ace => 'As',
            default => $this->value,
        };
    }

    /**
     * SETUP-06: 7 < 8 < 9 < 10 < Bube < Dame < König < As.
     */
    public function strength(): int
    {
        return array_search($this, self::cases(), true) + 1;
    }

    /**
     * SCORE-01.
     */
    public function penaltyPoints(): int
    {
        return match ($this) {
            self::Seven => 7,
            self::Eight => 8,
            self::Nine => 9,
            self::Ten, self::Queen, self::King => 10,
            self::Jack => 20,
            self::Ace => 11,
        };
    }
}
