<?php

namespace App\Game\Bot;

use App\Game\Card\Suit;
use App\Game\Round\Play;

final readonly class BotMove
{
    private function __construct(
        public ?Play $play = null,
        public ?Suit $startWish = null,
    ) {
    }

    public static function play(Play $play): self
    {
        return new self(play: $play);
    }

    public static function draw(): self
    {
        return new self();
    }

    public static function wishStartSuit(Suit $suit): self
    {
        return new self(startWish: $suit);
    }

    public function isDraw(): bool
    {
        return null === $this->play && null === $this->startWish;
    }
}
