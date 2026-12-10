<?php

namespace App\Game\Round;

use App\Game\Card\Suit;

/**
 * Collects what the effects of a play do. Round applies the outcome to the state afterwards.
 */
final class TurnOutcome
{
    public int $penalty = 0;
    public int $reversals = 0;
    public int $skips = 0;
    public ?Suit $wish = null;
}
