<?php

namespace App\Game\Bot;

use App\Game\Card\Card;
use App\Game\Card\Rank;
use App\Game\Card\Suit;
use App\Game\Round\Call;
use App\Game\Round\Play;
use App\Game\Round\Round;
use Random\Randomizer;

/**
 * A bot that plays legal moves with a few simple preferences:
 * it extends draw chains, gets rid of cards with many penalty points first and keeps jacks for later.
 */
final readonly class SimpleBot
{
    public function __construct(
        private Randomizer $randomizer,
    ) {
    }

    public function decide(Round $round, string $playerId): BotMove
    {
        $hand = $round->state()->player($playerId)->hand;

        if ($round->needsStartWish()) {
            return BotMove::wishStartSuit($this->favouriteSuit($hand) ?? $round->state()->topCard()->suit);
        }

        $options = $round->legalPlays($playerId);
        if ([] === $options) {
            return BotMove::draw();
        }

        $best = null;
        $bestScore = \PHP_INT_MIN;
        foreach ($options as $cards) {
            $score = $this->score($cards, \count($hand)) * 10 + $this->randomizer->getInt(0, 9);
            if ($score > $bestScore) {
                $best = $cards;
                $bestScore = $score;
            }
        }
        \assert(null !== $best);

        $left = \count($hand) - \count($best);
        $rest = $this->without($hand, $best);

        return BotMove::play(new Play(
            $playerId,
            $best,
            $best[0]->is(Rank::Jack) ? ($this->favouriteSuit($rest) ?? $best[0]->suit) : null,
            match ($left) {
                0 => Call::MauMau,
                1 => Call::Mau,
                default => Call::None,
            },
        ));
    }

    /**
     * @param list<Card> $cards
     */
    private function score(array $cards, int $handSize): int
    {
        $card = $cards[0];
        $score = array_sum(array_map(static fn (Card $c): int => $c->rank->penaltyPoints(), $cards));

        if ($card->is(Rank::Jack)) {
            // Ending with jacks multiplies the points of the others (SCORE-03, SCORE-04).
            return \count($cards) === $handSize ? 1000 : -50 + $score;
        }
        if ($card->is(Rank::Seven) || $card->is(Rank::Eight)) {
            $score += 15;
        }

        return $score;
    }

    /**
     * @param list<Card> $hand
     */
    private function favouriteSuit(array $hand): ?Suit
    {
        $counts = [];
        foreach ($hand as $card) {
            if (!$card->is(Rank::Jack)) {
                $counts[$card->suit->value] = ($counts[$card->suit->value] ?? 0) + 1;
            }
        }
        if ([] === $counts) {
            return null;
        }
        arsort($counts);

        return Suit::from((string) array_key_first($counts));
    }

    /**
     * @param list<Card> $hand
     * @param list<Card> $cards
     *
     * @return list<Card>
     */
    private function without(array $hand, array $cards): array
    {
        foreach ($cards as $card) {
            foreach ($hand as $index => $held) {
                if ($held->equals($card)) {
                    unset($hand[$index]);
                    break;
                }
            }
        }

        return array_values($hand);
    }
}
