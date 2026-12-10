<?php

namespace App\Game\Card;

enum Suit: string
{
    case Clubs = 'C';
    case Spades = 'S';
    case Hearts = 'H';
    case Diamonds = 'D';

    public function label(): string
    {
        return match ($this) {
            self::Clubs => 'Kreuz',
            self::Spades => 'Pik',
            self::Hearts => 'Herz',
            self::Diamonds => 'Karo',
        };
    }
}
