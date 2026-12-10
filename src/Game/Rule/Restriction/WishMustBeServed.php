<?php

namespace App\Game\Rule\Restriction;

use App\Game\Rule\PlayRestriction;
use App\Game\Round\Play;
use App\Game\Round\RoundState;

final class WishMustBeServed implements PlayRestriction
{
    public function ruleId(): string
    {
        return 'JACK-03';
    }

    public function violation(RoundState $state, Play $play): ?string
    {
        if (null === $state->wish || $play->first()->suit === $state->wish) {
            return null;
        }

        return \sprintf('%s is wished.', $state->wish->label());
    }
}
