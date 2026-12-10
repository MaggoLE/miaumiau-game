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

    #[TestDox('MATCH-01: with a fixed round count, the match is over after that many rounds and the fewest penalty points win')]
    public function testRoundCount(): void
    {
        $match = self::match(new MatchSettings(mode: MatchMode::RoundCount, roundCount: 3));

        for ($i = 1; $i <= 3; ++$i) {
            self::assertFalse($match->isOver());
            self::playRound($match);
        }

        self::assertTrue($match->isOver());
        self::assertCount(3, $match->results());
        $lowest = min($match->totals());
        foreach ($match->winners() as $winner) {
            self::assertSame($lowest, $match->totals()[$winner]);
        }
    }

    #[TestDox('MATCH-03: a tie after the last round of a fixed round count leads to a tiebreak round')]
    public function testTiebreakAfterRoundCount(): void
    {
        $match = new GameMatch(['a', 'b', 'c'], new MatchSettings(mode: MatchMode::RoundCount, roundCount: 2), RuleBook::standard(), new Randomizer(new Xoshiro256StarStar(5)));

        self::finishRoundWith($match, winner: 'a', hands: ['a' => ['H9'], 'b' => ['C10'], 'c' => ['D10']]);
        self::finishRoundWith($match, winner: 'b', hands: ['a' => ['C10'], 'b' => ['H9'], 'c' => ['D10']]);

        self::assertFalse($match->isOver());
        self::assertSame(['a', 'b'], $match->tiebreakPlayers());
        $match->startNextRound();
        self::assertTrue($match->isTiebreakRound());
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

    #[TestDox('MATCH-02: a player who leaves is out of the match and loses it')]
    public function testElimination(): void
    {
        $match = self::match(new MatchSettings(mode: MatchMode::ScoreLimit, scoreLimit: 10000));
        $match->startNextRound();

        $match->eliminate('b');

        self::assertSame(['a', 'c'], $match->remainingPlayers());
        self::assertFalse($match->currentRound()?->state()->player('b')->active);
        self::assertArrayNotHasKey('b', $match->currentRound()?->result()?->penaltyPoints ?? []);
    }

    #[TestDox('MATCH-03: a tie for the fewest penalty points leads to a tiebreak round of the tied players')]
    public function testTiebreak(): void
    {
        $match = new GameMatch(['a', 'b', 'c'], new MatchSettings(mode: MatchMode::ScoreLimit, scoreLimit: 20), RuleBook::standard(), new Randomizer(new Xoshiro256StarStar(5)));

        // Round 1: a wins, b and c have 10 points each.
        self::finishRoundWith($match, winner: 'a', hands: ['a' => ['H9'], 'b' => ['C10'], 'c' => ['D10']]);
        self::assertFalse($match->isOver());

        // Round 2: b wins, a has 10 and c has 20 points in total. a and b are tied.
        self::finishRoundWith($match, winner: 'b', hands: ['a' => ['C10'], 'b' => ['H9'], 'c' => ['D10']]);
        self::assertSame(['a' => 10, 'b' => 10, 'c' => 20], $match->totals());
        self::assertFalse($match->isOver());
        self::assertSame(['a', 'b'], $match->tiebreakPlayers());

        $round = $match->startNextRound();
        self::assertTrue($match->isTiebreakRound());
        self::assertSame(['a', 'b'], array_map(static fn ($p): string => $p->id, $round->state()->players));

        Autoplay::finish($round, new Randomizer(new Xoshiro256StarStar(9)));
        $result = $match->completeRound();

        self::assertTrue($match->isOver());
        self::assertSame([$result->winnerId], $match->winners());
        self::assertSame(['a' => 10, 'b' => 10, 'c' => 20], $match->totals());
    }

    /**
     * @param array<string, list<string>> $hands
     */
    private static function finishRoundWith(GameMatch $match, string $winner, array $hands): void
    {
        $round = $match->startNextRound();
        $state = $round->state();
        foreach ($state->players as $player) {
            $player->hand = \App\Game\Card\Card::listFromCodes(...$hands[$player->id]);
        }
        $state->discardPile = [\App\Game\Card\Card::fromCode('H10')];
        $state->current = $state->indexOf($winner);
        $state->pendingDraw = 0;
        $state->wish = null;
        $state->startWishPending = false;
        $state->skips = [];

        $round->play(new \App\Game\Round\Play($winner, [\App\Game\Card\Card::fromCode('H9')], call: \App\Game\Round\Call::MauMau));
        $match->completeRound();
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
