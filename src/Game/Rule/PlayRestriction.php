<?php

namespace App\Game\Rule;

use App\Game\Round\Play;
use App\Game\Round\RoundState;

/**
 * A rule that forbids certain plays. A play is legal when no restriction forbids it.
 *
 * A restriction only looks at the situation it is about and allows everything else.
 */
interface PlayRestriction
{
    /**
     * The rule ID in Game-Rules.md, for example "PLAY-02".
     */
    public function ruleId(): string;

    /**
     * Returns the reason when the play is forbidden, or null when this rule allows it.
     */
    public function violation(RoundState $state, Play $play): ?string;
}
