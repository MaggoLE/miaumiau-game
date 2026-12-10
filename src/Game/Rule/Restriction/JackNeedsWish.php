<?php

namespace App\Game\Rule\Restriction;

use App\Game\Card\Rank;
use App\Game\Rule\PlayRestriction;
use App\Game\Round\Play;
use App\Game\Round\RoundState;

/**
 * A jack needs a wished suit, except when it is the player's last card and the round ends.
 */
final class JackNeedsWish implements PlayRestriction
{
    public function ruleId(): string
    {
        return 'JACK-02';
    }

    public function violation(RoundState $state, Play $play): ?string
    {
        if (!$play->first()->is(Rank::Jack) || null !== $play->wish || null === $play->playerId) {
            return null;
        }
        if ($state->player($play->playerId)->handSize() === $play->count()) {
            return null;
        }

        return 'Choose a suit to wish.';
    }
}
