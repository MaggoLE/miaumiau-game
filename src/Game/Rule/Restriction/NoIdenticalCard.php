<?php

namespace App\Game\Rule\Restriction;

use App\Game\Rule\PlayRestriction;
use App\Game\Round\Play;
use App\Game\Round\RoundState;

final class NoIdenticalCard implements PlayRestriction
{
    public function ruleId(): string
    {
        return 'PLAY-02';
    }

    public function violation(RoundState $state, Play $play): ?string
    {
        if ($play->first()->equals($state->topCard())) {
            return \sprintf('%s cannot be played on an identical card.', $play->first()->label());
        }

        return null;
    }
}
