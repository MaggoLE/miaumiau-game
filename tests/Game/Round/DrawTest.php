<?php

namespace App\Tests\Game\Round;

use App\Tests\Game\RoundTestCase;
use PHPUnit\Framework\Attributes\TestDox;

final class DrawTest extends RoundTestCase
{
    #[TestDox('DRAW-01: a player who cannot play draws 1 card, and the turn ends even if the card fits')]
    public function testDrawEndsTurn(): void
    {
        $round = self::round(['a' => ['DQ'], 'b' => ['C8']], ['H10'], drawPile: ['S7', 'H9']);

        self::assertSame([], $round->legalPlays('a'));
        $round->draw('a');

        self::assertSame(['DQ', 'H9'], self::hand($round, 'a'));
        self::assertSame('b', $round->currentPlayerId());
    }

    #[TestDox('DRAW-02: a player can draw although a card fits')]
    public function testVoluntaryDraw(): void
    {
        $round = self::round(['a' => ['H9'], 'b' => ['C8']], ['H10']);

        $round->draw('a');

        self::assertSame(2, self::handSize($round, 'a'));
        self::assertSame('b', $round->currentPlayerId());
    }

    #[TestDox('DRAW-03: an empty draw pile is refilled from the discard pile, the top card stays')]
    public function testRefill(): void
    {
        $round = self::round(['a' => ['DQ'], 'b' => ['C8']], ['C9', 'D9', 'H10'], drawPile: []);

        $round->draw('a');

        self::assertSame(2, self::handSize($round, 'a'));
        self::assertSame(['H10'], array_map(strval(...), $round->state()->discardPile));
        self::assertCount(1, $round->state()->drawPile);
    }

    #[TestDox('DRAW-04: when no cards are left, the rest of the penalty is void')]
    public function testNoCardsLeft(): void
    {
        $round = self::round(['a' => ['DQ'], 'b' => ['C8']], ['C9', 'H7'], drawPile: ['S7'], pendingDraw: 3);

        $round->draw('a');

        self::assertSame(3, self::handSize($round, 'a'));
        self::assertSame([], $round->state()->drawPile);
        self::assertSame(0, $round->state()->pendingDraw);
    }
}
