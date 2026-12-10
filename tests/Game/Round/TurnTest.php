<?php

namespace App\Tests\Game\Round;

use App\Tests\Game\RoundTestCase;
use PHPUnit\Framework\Attributes\TestDox;

final class TurnTest extends RoundTestCase
{
    #[TestDox('TURN-01: the first player without cards wins the round')]
    public function testGoal(): void
    {
        $round = self::round(['a' => ['H9'], 'b' => ['C7']], ['H10']);

        $round->play(self::play('a', 'H9', call: \App\Game\Round\Call::MauMau));

        self::assertSame('a', $round->result()?->winnerId);
    }

    #[TestDox('TURN-02: the turn passes clockwise')]
    public function testClockwise(): void
    {
        $round = self::round(['a' => ['H9', 'HQ'], 'b' => ['H8', 'HK'], 'c' => ['C7', 'CQ']], ['H10']);

        self::assertSame('a', $round->currentPlayerId());
        $round->draw('a');
        self::assertSame('b', $round->currentPlayerId());
        $round->draw('b');
        self::assertSame('c', $round->currentPlayerId());
        $round->draw('c');
        self::assertSame('a', $round->currentPlayerId());
    }

    #[TestDox('TURN-03: only the player on turn can play, and only cards in the hand')]
    public function testOnlyCurrentPlayerWithOwnCards(): void
    {
        $round = self::round(['a' => ['H9', 'HQ'], 'b' => ['H8', 'HK']], ['H10']);

        self::assertForbiddenBy('TURN-03', $round, self::play('b', 'H8'));
        self::assertForbiddenBy('TURN-03', $round, self::play('a', 'HK'));
    }

    #[TestDox('TURN-03: a play ends the turn')]
    public function testPlayEndsTurn(): void
    {
        $round = self::round(['a' => ['H9', 'HQ', 'HK'], 'b' => ['H8', 'HK']], ['H10']);

        $round->play(self::play('a', 'H9'));

        self::assertSame('b', $round->currentPlayerId());
    }
}
