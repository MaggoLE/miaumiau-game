<?php

namespace App\Game\Rule\Effect;

use App\Game\Card\Rank;
use App\Game\Rule\CardEffect;
use App\Game\Round\Play;
use App\Game\Round\TurnOutcome;

/**
 * CHAIN-01: a 7 adds 3 cards, an 8 adds 1 card. Doubles count twice (PLAY-04).
 */
final class DrawChain implements CardEffect
{
    public function ruleId(): string
    {
        return 'CHAIN-01';
    }

    public function apply(Play $play, TurnOutcome $outcome): void
    {
        $outcome->penalty += 3 * $play->countOf(Rank::Seven) + $play->countOf(Rank::Eight);
    }
}
