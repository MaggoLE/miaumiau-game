<?php

namespace App\Game\Rule\Scoring;

use App\Game\Card\Rank;
use App\Game\Rule\FinishMultiplier;
use App\Game\Round\Play;

/**
 * SCORE-03: last card a jack, x2. SCORE-04: last cards a double of jacks, x4.
 */
final class JackFinish implements FinishMultiplier
{
    public function ruleId(): string
    {
        return 'SCORE-03';
    }

    public function multiplierFor(Play $finishingPlay): ?int
    {
        if (!$finishingPlay->consistsOnlyOf(Rank::Jack)) {
            return null;
        }

        return 2 === $finishingPlay->count() ? 4 : 2;
    }
}
