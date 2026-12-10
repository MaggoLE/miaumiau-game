<?php

namespace App\Game\Rule\Restriction;

use App\Game\Card\Rank;
use App\Game\Rule\PlayRestriction;
use App\Game\Round\Play;
use App\Game\Round\RoundState;

/**
 * "Bube auf Bube stinkt". The second jack of a player's own double is allowed by PLAY-03.
 */
final class NoJackOnJack implements PlayRestriction
{
    public function ruleId(): string
    {
        return 'JACK-04';
    }

    public function violation(RoundState $state, Play $play): ?string
    {
        if ($play->first()->is(Rank::Jack) && $state->topCard()->is(Rank::Jack)) {
            return 'A jack cannot be played on a jack.';
        }

        return null;
    }
}
