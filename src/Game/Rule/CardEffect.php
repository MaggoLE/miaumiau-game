<?php

namespace App\Game\Rule;

use App\Game\Round\Play;
use App\Game\Round\TurnOutcome;

/**
 * What a played card does, for example a 7 that adds 3 cards to the draw chain.
 */
interface CardEffect
{
    public function ruleId(): string;

    public function apply(Play $play, TurnOutcome $outcome): void;
}
