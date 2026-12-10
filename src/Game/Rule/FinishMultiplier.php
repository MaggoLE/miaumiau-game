<?php

namespace App\Game\Rule;

use App\Game\Round\Play;

/**
 * Multiplies the penalty points of the other players, depending on the play that ended the round.
 */
interface FinishMultiplier
{
    public function ruleId(): string;

    /**
     * Returns the multiplier, or null when this rule does not apply.
     */
    public function multiplierFor(Play $finishingPlay): ?int;
}
