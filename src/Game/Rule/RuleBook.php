<?php

namespace App\Game\Rule;

use App\Game\Round\Play;
use App\Game\Round\RoundState;
use App\Game\Round\TurnOutcome;

/**
 * The set of rules a round is played with. A new rule is a new class added to standard().
 */
final readonly class RuleBook
{
    /**
     * @param list<PlayRestriction>  $restrictions
     * @param list<CardEffect>       $effects
     * @param list<FinishMultiplier> $finishMultipliers
     */
    public function __construct(
        public array $restrictions,
        public array $effects,
        public array $finishMultipliers,
    ) {
    }

    public static function standard(): self
    {
        return new self(
            restrictions: [
                new Restriction\DoubleMustBeIdentical(),
                new Restriction\ChainMustBeExtendedOrDrawn(),
                new Restriction\WishMustBeServed(),
                new Restriction\NoJackOnJack(),
                new Restriction\MatchSuitOrRank(),
                new Restriction\NoIdenticalCard(),
                new Restriction\JackNeedsWish(),
            ],
            effects: [
                new Effect\DrawChain(),
                new Effect\ReverseDirection(),
                new Effect\SkipNextPlayer(),
                new Effect\WishColor(),
            ],
            finishMultipliers: [
                new Scoring\JackFinish(),
            ],
        );
    }

    /**
     * @return array{0: string, 1: string}|null rule ID and reason of the first violation
     */
    public function findViolation(RoundState $state, Play $play): ?array
    {
        foreach ($this->restrictions as $restriction) {
            $reason = $restriction->violation($state, $play);
            if (null !== $reason) {
                return [$restriction->ruleId(), $reason];
            }
        }

        return null;
    }

    public function outcomeOf(Play $play): TurnOutcome
    {
        $outcome = new TurnOutcome();
        foreach ($this->effects as $effect) {
            $effect->apply($play, $outcome);
        }

        return $outcome;
    }

    public function finishMultiplier(Play $finishingPlay): int
    {
        $multiplier = 1;
        foreach ($this->finishMultipliers as $rule) {
            $multiplier = max($multiplier, $rule->multiplierFor($finishingPlay) ?? 1);
        }

        return $multiplier;
    }
}
