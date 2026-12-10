<?php

namespace App\Tests\Game\Round;

use App\Game\GameMatch\MatchSettings;
use App\Tests\Game\RoundTestCase;
use PHPUnit\Framework\Attributes\TestDox;

final class OnlineTest extends RoundTestCase
{
    #[TestDox('ONLINE-01: the turn time limit is 30 seconds by default, at most 60 seconds, or off')]
    public function testTimeLimit(): void
    {
        self::assertSame(30, new MatchSettings()->turnTimeLimit);
        self::assertSame(60, new MatchSettings(turnTimeLimit: 60)->turnTimeLimit);
        self::assertNull(new MatchSettings(turnTimeLimit: null)->turnTimeLimit);

        $this->expectException(\InvalidArgumentException::class);
        new MatchSettings(turnTimeLimit: 61);
    }

    #[TestDox('ONLINE-02: when the time is up, the player draws 1 card')]
    public function testTimeout(): void
    {
        $round = self::round(['a' => ['H9'], 'b' => ['C8']], ['H10']);

        $round->timeout('a');

        self::assertSame(2, self::handSize($round, 'a'));
        self::assertSame('b', $round->currentPlayerId());
    }

    #[TestDox('ONLINE-02: when the time is up during a chain, the player draws the chain')]
    public function testTimeoutDuringChain(): void
    {
        $round = self::round(['a' => ['H9'], 'b' => ['C8']], ['H7'], pendingDraw: 4);

        $round->timeout('a');

        self::assertSame(5, self::handSize($round, 'a'));
    }

    #[TestDox('ONLINE-03: a player who leaves is out, the cards go into the draw pile')]
    public function testLeave(): void
    {
        $round = self::round(['a' => ['H9', 'HQ'], 'b' => ['C8', 'CQ'], 'c' => ['D8']], ['H10'], drawPile: ['S7']);

        $round->leave('a');

        self::assertFalse($round->state()->player('a')->active);
        self::assertSame([], self::hand($round, 'a'));
        self::assertCount(3, $round->state()->drawPile);
        self::assertSame('b', $round->currentPlayerId());
        self::assertFalse($round->isFinished());

        $round->draw('b');
        self::assertSame('c', $round->currentPlayerId());
        $round->draw('c');
        self::assertSame('b', $round->currentPlayerId());
    }

    #[TestDox('ONLINE-04: the last remaining player wins the round')]
    public function testLastPlayerWins(): void
    {
        $round = self::round(['a' => ['H9'], 'b' => ['C8']], ['H10']);

        $round->leave('a');

        self::assertSame('b', $round->result()?->winnerId);
        self::assertSame(['b' => 0], $round->result()?->penaltyPoints);
    }
}
