<?php

namespace App\Game\Rule\Restriction;

use App\Game\Card\Rank;
use App\Game\Rule\PlayRestriction;
use App\Game\Round\Play;
use App\Game\Round\RoundState;

/**
 * CHAIN-02 and CHAIN-06: while a draw chain is open, only a 7 or 8 that extends it can be played.
 */
final class ChainMustBeExtendedOrDrawn implements PlayRestriction
{
    public function ruleId(): string
    {
        return 'CHAIN-02';
    }

    public function violation(RoundState $state, Play $play): ?string
    {
        if (!$state->isChainOpen()) {
            return null;
        }

        $card = $play->first();
        $top = $state->topCard();
        if (!$card->is(Rank::Seven) && !$card->is(Rank::Eight)) {
            return 'A draw chain is open: extend it with a 7 or 8, or draw.';
        }
        if ($card->rank !== $top->rank && $card->suit !== $top->suit) {
            return \sprintf('A %s only extends a chain on a %s of the same suit.', $card->rank->label(), $top->rank->label());
        }

        return null;
    }
}
