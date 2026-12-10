<?php

namespace App\Tests\Game\Round;

use App\Game\Round\Call;
use App\Tests\Game\RoundTestCase;
use PHPUnit\Framework\Attributes\TestDox;

final class CallTest extends RoundTestCase
{
    #[TestDox('CALL-01: a player with 1 card left says "Mau"')]
    public function testMau(): void
    {
        $round = self::round(['a' => ['H9', 'CQ'], 'b' => ['C8']], ['H10']);

        $round->play(self::play('a', 'H9', call: Call::Mau));

        self::assertSame(['CQ'], self::hand($round, 'a'));
    }

    #[TestDox('CALL-01: a forgotten "Mau" costs 1 card')]
    public function testForgottenMau(): void
    {
        $round = self::round(['a' => ['H9', 'CQ'], 'b' => ['C8']], ['H10']);

        $round->play(self::play('a', 'H9'));

        self::assertSame(2, self::handSize($round, 'a'));
    }

    #[TestDox('CALL-01: a double that leaves 1 card needs "Mau"')]
    public function testMauAfterDouble(): void
    {
        $round = self::round(['a' => ['H9', 'H9', 'CQ'], 'b' => ['C8']], ['H10']);

        $round->play(self::play('a', 'H9 H9'));

        self::assertSame(2, self::handSize($round, 'a'));
    }

    #[TestDox('CALL-02: a forgotten "Mau Mau" costs 1 card and the round goes on')]
    public function testForgottenMauMau(): void
    {
        $round = self::round(['a' => ['H9'], 'b' => ['C8']], ['H10']);

        $round->play(self::play('a', 'H9'));

        self::assertFalse($round->isFinished());
        self::assertSame(1, self::handSize($round, 'a'));
        self::assertSame('b', $round->currentPlayerId());
    }

    #[TestDox('CALL-02: "Mau Mau" is also needed when the last two cards are played together')]
    public function testMauMauWithDouble(): void
    {
        $round = self::round(['a' => ['H9', 'H9'], 'b' => ['C8']], ['H10']);

        $round->play(self::play('a', 'H9 H9', call: Call::MauMau));

        self::assertSame('a', $round->result()?->winnerId);
    }

    #[TestDox('CALL-03: a false call costs 3 cards')]
    public function testFalseCall(): void
    {
        $round = self::round(['a' => ['H9', 'CQ', 'CK'], 'b' => ['C8']], ['H10']);
        $round->play(self::play('a', 'H9', call: Call::Mau));
        self::assertSame(5, self::handSize($round, 'a'));

        $round = self::round(['a' => ['H9', 'CQ'], 'b' => ['C8']], ['H10']);
        $round->play(self::play('a', 'H9', call: Call::MauMau));
        self::assertSame(4, self::handSize($round, 'a'));
    }
}
