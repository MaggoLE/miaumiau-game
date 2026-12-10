<?php

namespace App\Tests\Game\Round;

use App\Game\Card\Suit;
use App\Tests\Game\RoundTestCase;
use PHPUnit\Framework\Attributes\TestDox;

final class ChainTest extends RoundTestCase
{
    #[TestDox('CHAIN-01: a 7 adds 3 cards, an 8 adds 1 card')]
    public function testStartChain(): void
    {
        $round = self::round(['a' => ['H7', 'HQ'], 'b' => ['C8', 'CQ']], ['H10']);
        $round->play(self::play('a', 'H7'));
        self::assertSame(3, $round->state()->pendingDraw);

        $round = self::round(['a' => ['H8', 'HQ'], 'b' => ['C8', 'CQ']], ['H10']);
        $round->play(self::play('a', 'H8'));
        self::assertSame(1, $round->state()->pendingDraw);
    }

    #[TestDox('CHAIN-02: on a 7, any 7 or an 8 of the same suit extends the chain')]
    public function testExtendSeven(): void
    {
        $round = self::round(['a' => ['S7', 'C8', 'H8'], 'b' => ['D9']], ['C7'], pendingDraw: 3);

        self::assertAllowed($round, self::play('a', 'S7'));
        self::assertAllowed($round, self::play('a', 'C8'));
        self::assertForbiddenBy('CHAIN-02', $round, self::play('a', 'H8'));
    }

    #[TestDox('CHAIN-02: on an 8, any 8 or a 7 of the same suit extends the chain')]
    public function testExtendEight(): void
    {
        $round = self::round(['a' => ['S8', 'C7', 'H7'], 'b' => ['D9']], ['C8'], pendingDraw: 1);

        self::assertAllowed($round, self::play('a', 'S8'));
        self::assertAllowed($round, self::play('a', 'C7'));
        self::assertForbiddenBy('CHAIN-02', $round, self::play('a', 'H7'));
    }

    #[TestDox('CHAIN-02: an identical card cannot extend the chain')]
    public function testNoIdenticalExtension(): void
    {
        $round = self::round(['a' => ['C7'], 'b' => ['D9']], ['C7'], pendingDraw: 3);

        self::assertForbiddenBy('PLAY-02', $round, self::play('a', 'C7'));
    }

    #[TestDox('CHAIN-03: penalties add up, 7 + 7 + 8 makes 7 cards')]
    public function testAddUp(): void
    {
        $round = self::round(
            ['a' => ['C7', 'DQ'], 'b' => ['S7', 'DK'], 'c' => ['S8', 'D10'], 'd' => ['HQ']],
            ['C10'],
            drawPile: ['H9', 'H9', 'H10', 'H10', 'HK', 'HK', 'HA', 'HA'],
        );

        $round->play(self::play('a', 'C7'));
        $round->play(self::play('b', 'S7'));
        $round->play(self::play('c', 'S8'));
        self::assertSame(7, $round->state()->pendingDraw);

        $round->draw('d');
        self::assertSame(8, self::handSize($round, 'd'));
    }

    #[TestDox('CHAIN-04: extending is optional, a player who does not extend draws the whole chain')]
    public function testDrawInsteadOfExtending(): void
    {
        $round = self::round(['a' => ['S7', 'DQ'], 'b' => ['D9']], ['C7'], pendingDraw: 3);

        $round->draw('a');

        self::assertSame(5, self::handSize($round, 'a'));
        self::assertSame(0, $round->state()->pendingDraw);
    }

    #[TestDox('CHAIN-05: after the chain is drawn, the next player plays normally on the 7')]
    public function testAfterChain(): void
    {
        $round = self::round(['a' => ['DQ'], 'b' => ['C9', 'D9']], ['C7'], pendingDraw: 3);

        $round->draw('a');

        self::assertSame('b', $round->currentPlayerId());
        self::assertAllowed($round, self::play('b', 'C9'));
        self::assertForbiddenBy('PLAY-01', $round, self::play('b', 'D9'));
    }

    #[TestDox('CHAIN-06: no other card, not even a jack, can be played on an open chain')]
    public function testNoJackOnChain(): void
    {
        $round = self::round(['a' => ['CJ', 'C9'], 'b' => ['D9']], ['C7'], pendingDraw: 3);

        self::assertForbiddenBy('CHAIN-02', $round, self::play('a', 'CJ', Suit::Hearts));
        self::assertForbiddenBy('CHAIN-02', $round, self::play('a', 'C9'));
    }
}
