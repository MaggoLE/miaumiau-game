<?php

namespace App\Game\Rule\Effect;

use App\Game\Card\Rank;
use App\Game\Rule\CardEffect;
use App\Game\Round\Play;
use App\Game\Round\TurnOutcome;

/**
 * JACK-02: a double of jacks makes one wish (PLAY-04). For a start card jack, the first player wishes (JACK-05).
 */
final class WishColor implements CardEffect
{
    public function ruleId(): string
    {
        return 'JACK-02';
    }

    public function apply(Play $play, TurnOutcome $outcome): void
    {
        if ($play->first()->is(Rank::Jack)) {
            $outcome->wish = $play->wish;
        }
    }
}
