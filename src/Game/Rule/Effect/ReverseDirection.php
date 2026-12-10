<?php

namespace App\Game\Rule\Effect;

use App\Game\Card\Rank;
use App\Game\Rule\CardEffect;
use App\Game\Round\Play;
use App\Game\Round\TurnOutcome;

/**
 * DIR-01. Round ignores the reversal with two players (DIR-02).
 */
final class ReverseDirection implements CardEffect
{
    public function ruleId(): string
    {
        return 'DIR-01';
    }

    public function apply(Play $play, TurnOutcome $outcome): void
    {
        $outcome->reversals += $play->countOf(Rank::Nine);
    }
}
