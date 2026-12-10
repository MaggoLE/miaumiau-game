<?php

namespace App\Tests\Game;

use App\Game\GameMatch\GameMatch;
use App\Game\GameMatch\MatchMode;
use App\Game\GameMatch\MatchSettings;
use App\Game\GameMatch\StartPlayerMode;
use App\Game\Rule\RuleBook;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;
use Random\Engine\Xoshiro256StarStar;
use Random\Randomizer;

final class MatchTest extends TestCase
{
    #[TestDox('MATCH-01: a single round match is over after one round')]
    public function testSingleRound(): void
    {
        $match = self::match(new MatchSettings());

        self::playRound($match);

        self::assertTrue($match->isOver());
        $result = $match->results()[0];
        self::assertSame([$result->winnerId], $match->winners());
    }

    #[TestDox('MATCH-01: with a score limit, rounds go on until a player reaches the limit')]
    public function testScoreLimit(): void
    {
        $match = self::match(new MatchSettings(mode: MatchMode::ScoreLimit, scoreLimit: 300));

        while (!$match->isOver()) {
            self::playRound($match);
        }

        self::assertGreaterThan(1, \count($match->results()));
        self::assertGreaterThanOrEqual(300, max($match->totals()));
        $lowest = min($match->totals());
        foreach ($match->winners() as $winner) {
            self::assertSame($lowest, $match->totals()[$winner]);
        }
    }

    #[TestDox('SETUP-05: the start player rotates from round to round')]
    public function testRotatingStartPlayer(): void
    {
        $match = self::match(new MatchSettings(startPlayer: StartPlayerMode::Rotate, mode: MatchMode::ScoreLimit, scoreLimit: 10000));

        foreach (['a', 'b', 'c', 'a'] as $expected) {
            $round = $match->startNextRound();
            // An ace as start card skips the start player, so the START_CARD event names the start player.
            self::assertSame($expected, $round->releaseEvents()[0]->playerId);
            Autoplay::finish($round, new Randomizer(new Xoshiro256StarStar(7)));
            $match->completeRound();
        }
    }

    #[TestDox('SETUP-05: the start player can be random')]
    public function testRandomStartPlayer(): void
    {
        $match = self::match(new MatchSettings(startPlayer: StartPlayerMode::Random));

        $round = $match->startNextRound();

        self::assertContains($round->currentPlayerId(), ['a', 'b', 'c']);
    }

    #[TestDox('ONLINE-03: a player who leaves is out of the match and loses it (OP-4)')]
    public function testElimination(): void
    {
        $match = self::match(new MatchSettings(mode: MatchMode::ScoreLimit, scoreLimit: 10000));
        $match->startNextRound();

        $match->eliminate('b');

        self::assertSame(['a', 'c'], $match->remainingPlayers());
        self::assertFalse($match->currentRound()?->state()->player('b')->active);
    }

    #[TestDox('ONLINE-04: when only one player is left, the match is over and that player wins')]
    public function testLastPlayerWinsMatch(): void
    {
        $match = new GameMatch(['a', 'b'], new MatchSettings(mode: MatchMode::ScoreLimit), RuleBook::standard(), new Randomizer(new Xoshiro256StarStar(3)));
        $match->startNextRound();

        $match->eliminate('a');
        $match->completeRound();

        self::assertTrue($match->isOver());
        self::assertSame(['b'], $match->winners());
    }

    private static function match(MatchSettings $settings): GameMatch
    {
        return new GameMatch(['a', 'b', 'c'], $settings, RuleBook::standard(), new Randomizer(new Xoshiro256StarStar(11)));
    }

    private static function playRound(GameMatch $match): void
    {
        $round = $match->startNextRound();
        Autoplay::finish($round, new Randomizer(new Xoshiro256StarStar(\count($match->results()) + 1)));
        $match->completeRound();
    }
}
