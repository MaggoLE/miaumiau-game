<?php

namespace App\Tests\Game\Round;

use App\Game\Card\Rank;
use App\Game\Round\Call;
use App\Game\Round\IllegalMove;
use App\Tests\Game\RoundTestCase;
use PHPUnit\Framework\Attributes\TestDox;

final class EndAndScoreTest extends RoundTestCase
{
    #[TestDox('END-01: the round ends as soon as a player plays the last card')]
    public function testEnd(): void
    {
        $round = self::round(['a' => ['H9'], 'b' => ['C8']], ['H10']);

        $round->play(self::play('a', 'H9', call: Call::MauMau));

        self::assertTrue($round->isFinished());
        $this->expectException(IllegalMove::class);
        $round->draw('b');
    }

    #[TestDox('END-02: a round ended with a 7 ends when another player draws the chain')]
    public function testEndWithSeven(): void
    {
        $round = self::round(['a' => ['H7'], 'b' => ['CQ']], ['H10'], drawPile: ['S9', 'S10', 'SK']);

        $round->play(self::play('a', 'H7', call: Call::MauMau));
        self::assertFalse($round->isFinished());

        $round->draw('b');

        self::assertSame('a', $round->result()?->winnerId);
        self::assertSame(10 + 9 + 10 + 10, $round->result()?->penaltyPoints['b']);
    }

    #[TestDox('END-02: when the chain comes back to the finisher, the finisher draws and the round goes on')]
    public function testChainBackToFinisher(): void
    {
        $round = self::round(
            ['a' => ['H7'], 'b' => ['C7', 'CQ']],
            ['H10'],
            drawPile: ['S9', 'S10', 'SK', 'SQ', 'S8', 'D9'],
        );

        $round->play(self::play('a', 'H7', call: Call::MauMau));
        $round->play(self::play('b', 'C7', call: Call::Mau));

        self::assertFalse($round->isFinished());
        self::assertSame(6, self::handSize($round, 'a'));
        self::assertSame(0, $round->state()->pendingDraw);
        self::assertSame('b', $round->currentPlayerId());
    }

    #[TestDox('END-02: when two players reach 0 cards in one chain, the first one wins (OP-3)')]
    public function testTwoFinishersInOneChain(): void
    {
        $round = self::round(['a' => ['H7'], 'b' => ['C7'], 'c' => ['DQ']], ['H10']);

        $round->play(self::play('a', 'H7', call: Call::MauMau));
        $round->play(self::play('b', 'C7', call: Call::MauMau));
        $round->draw('c');

        self::assertSame('a', $round->result()?->winnerId);
        self::assertSame(0, $round->result()?->penaltyPoints['b']);
    }

    #[TestDox('SCORE-01: penalty points per card')]
    public function testCardValues(): void
    {
        $expected = [7, 8, 9, 10, 20, 10, 10, 11];

        self::assertSame($expected, array_map(static fn (Rank $rank): int => $rank->penaltyPoints(), Rank::cases()));
    }

    #[TestDox('SCORE-02: the other players count their cards, the winner gets 0')]
    public function testScoring(): void
    {
        $round = self::round(['a' => ['H9'], 'b' => ['CJ', 'CA'], 'c' => ['D7']], ['H10']);

        $round->play(self::play('a', 'H9', call: Call::MauMau));

        self::assertSame(['a' => 0, 'b' => 31, 'c' => 7], $round->result()?->penaltyPoints);
        self::assertSame(1, $round->result()?->multiplier);
    }

    #[TestDox('SCORE-03: ending with a jack doubles the penalty points')]
    public function testJackFinish(): void
    {
        $round = self::round(['a' => ['HJ'], 'b' => ['C9']], ['H10']);

        $round->play(self::play('a', 'HJ', call: Call::MauMau));

        self::assertSame(['a' => 0, 'b' => 18], $round->result()?->penaltyPoints);
    }

    #[TestDox('SCORE-04: ending with a double of jacks multiplies the penalty points by 4')]
    public function testDoubleJackFinish(): void
    {
        $round = self::round(['a' => ['HJ', 'HJ'], 'b' => ['C9']], ['H10']);

        $round->play(self::play('a', 'HJ HJ', call: Call::MauMau));

        self::assertSame(['a' => 0, 'b' => 36], $round->result()?->penaltyPoints);
    }
}
