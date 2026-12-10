<?php

namespace App\Game\Rule\Restriction;

use App\Game\Card\Rank;
use App\Game\Rule\PlayRestriction;
use App\Game\Round\Play;
use App\Game\Round\RoundState;

/**
 * PLAY-01, with the jack as wild card (JACK-01). An open chain (CHAIN-02) or wish (JACK-03) replaces this rule.
 */
final class MatchSuitOrRank implements PlayRestriction
{
    public function ruleId(): string
    {
        return 'PLAY-01';
    }

    public function violation(RoundState $state, Play $play): ?string
    {
        if ($state->isChainOpen() || null !== $state->wish) {
            return null;
        }

        $card = $play->first();
        $top = $state->topCard();
        if ($card->is(Rank::Jack) || $card->suit === $top->suit || $card->rank === $top->rank) {
            return null;
        }

        return \sprintf('%s does not match %s.', $card->label(), $top->label());
    }
}
