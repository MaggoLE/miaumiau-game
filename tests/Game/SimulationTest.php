<?php

namespace App\Tests\Game;

use App\Game\Round\Round;
use App\Game\Rule\RuleBook;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Random\Engine\Xoshiro256StarStar;
use Random\Randomizer;

/**
 * Plays many random rounds and checks rules that must hold after every move.
 */
final class SimulationTest extends TestCase
{
    /**
     * @return iterable<string, array{int}>
     */
    public static function playerCounts(): iterable
    {
        foreach (range(2, 6) as $count) {
            yield $count.' players' => [$count];
        }
    }

    #[DataProvider('playerCounts')]
    public function testRandomRoundsKeepAllCardsAndEnd(int $playerCount): void
    {
        $players = \array_slice(['a', 'b', 'c', 'd', 'e', 'f'], 0, $playerCount);

        for ($seed = 1; $seed <= 40; ++$seed) {
            $randomizer = new Randomizer(new Xoshiro256StarStar($seed * 100 + $playerCount));
            $round = Round::deal($players, 0, RuleBook::standard(), $randomizer);

            Autoplay::finish($round, $randomizer, static function (Round $round): void {
                $state = $round->state();
                $cards = \count($state->drawPile) + \count($state->discardPile);
                foreach ($state->players as $player) {
                    $cards += $player->handSize();
                }
                self::assertSame(64, $cards, 'Cards were lost or created.');
                self::assertGreaterThanOrEqual(0, $state->pendingDraw);
            });

            $result = $round->result();
            self::assertNotNull($result);
            self::assertSame(0, $result->penaltyPoints[$result->winnerId]);
            self::assertTrue($round->state()->player($result->winnerId)->hasEmptyHand());
        }
    }
}
