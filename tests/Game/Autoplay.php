<?php

namespace App\Tests\Game;

use App\Game\Card\Suit;
use App\Game\Round\Call;
use App\Game\Round\Play;
use App\Game\Round\Round;
use Random\Randomizer;

/**
 * Plays random legal moves until the round ends.
 */
final class Autoplay
{
    /**
     * @param (callable(Round): void)|null $afterEachMove
     */
    public static function finish(Round $round, Randomizer $randomizer, ?callable $afterEachMove = null, int $maxMoves = 20000): void
    {
        for ($move = 0; $move < $maxMoves && !$round->isFinished(); ++$move) {
            $playerId = $round->currentPlayerId();
            if ($round->needsStartWish()) {
                $round->wishStartSuit($playerId, $randomizer->shuffleArray(Suit::cases())[0]);
            }
            $plays = $round->legalPlays($playerId);

            if ([] === $plays) {
                $round->draw($playerId);
            } else {
                $cards = $plays[$randomizer->getInt(0, \count($plays) - 1)];
                $left = $round->state()->player($playerId)->handSize() - \count($cards);
                $round->play(new Play(
                    $playerId,
                    $cards,
                    $randomizer->shuffleArray(Suit::cases())[0],
                    match ($left) {
                        0 => Call::MauMau,
                        1 => Call::Mau,
                        default => Call::None,
                    },
                ));
            }

            if (null !== $afterEachMove) {
                $afterEachMove($round);
            }
        }

        if (!$round->isFinished()) {
            throw new \RuntimeException(\sprintf('The round did not end after %d moves.', $maxMoves));
        }
    }
}
