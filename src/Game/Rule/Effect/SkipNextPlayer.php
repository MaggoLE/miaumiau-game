<?php

namespace App\Game\Rule\Effect;

use App\Game\Card\Rank;
use App\Game\Rule\CardEffect;
use App\Game\Round\Play;
use App\Game\Round\TurnOutcome;

/**
 * SKIP-01 and SKIP-02: one skipped turn per ace.
 */
final class SkipNextPlayer implements CardEffect
{
    public function ruleId(): string
    {
        return 'SKIP-01';
    }

    public function apply(Play $play, TurnOutcome $outcome): void
    {
        $outcome->skips += $play->countOf(Rank::Ace);
    }
}
