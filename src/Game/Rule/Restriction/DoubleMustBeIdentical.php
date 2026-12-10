<?php

namespace App\Game\Rule\Restriction;

use App\Game\Rule\PlayRestriction;
use App\Game\Round\Play;
use App\Game\Round\RoundState;

final class DoubleMustBeIdentical implements PlayRestriction
{
    public function ruleId(): string
    {
        return 'PLAY-03';
    }

    public function violation(RoundState $state, Play $play): ?string
    {
        if ($play->count() > 2) {
            return 'At most two cards can be played at once.';
        }
        if (2 === $play->count() && !$play->cards[0]->equals($play->cards[1])) {
            return 'Two cards can only be played together when they are identical.';
        }

        return null;
    }
}
