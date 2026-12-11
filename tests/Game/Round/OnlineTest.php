<?php

namespace App\Tests\Game\Round;

use App\Game\GameMatch\MatchSettings;
use App\Tests\Game\RoundTestCase;
use PHPUnit\Framework\Attributes\TestDox;

final class OnlineTest extends RoundTestCase
{
    #[TestDox('ONLINE-01: the turn time limit is off by default, or at most 60 seconds')]
    public function testTimeLimit(): void
    {
        self::assertNull(new MatchSettings()->turnTimeLimit);
        self::assertSame(60, new MatchSettings(turnTimeLimit: 60)->turnTimeLimit);
        self::assertNull(new MatchSettings(turnTimeLimit: null)->turnTimeLimit);

        $this->expectException(\InvalidArgumentException::class);
        new MatchSettings(turnTimeLimit: 61);
    }

    #[TestDox('ONLINE-01: with two or more humans the time limit is required and at most 30 seconds')]
    public function testTimeLimitWithSeveralHumans(): void
    {
        self::assertTrue(new MatchSettings()->allowsHumans(1));
        self::assertTrue(new MatchSettings(turnTimeLimit: 60)->allowsHumans(1));

        self::assertTrue(new MatchSettings(turnTimeLimit: 30)->allowsHumans(2));
        self::assertTrue(new MatchSettings(turnTimeLimit: 10)->allowsHumans(6));
        self::assertFalse(new MatchSettings(turnTimeLimit: 31)->allowsHumans(2));
        self::assertFalse(new MatchSettings()->allowsHumans(2));
    }

    #[TestDox('ONLINE-03: a lost connection makes a player leave after 60 seconds, but only at a table with several humans')]
    public function testGracePeriod(): void
    {
        self::assertSame(60, MatchSettings::RECONNECT_GRACE_PERIOD);
        self::assertFalse(MatchSettings::eliminatesOnLostConnection(1));
        self::assertTrue(MatchSettings::eliminatesOnLostConnection(2));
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
