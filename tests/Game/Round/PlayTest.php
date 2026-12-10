<?php

namespace App\Tests\Game\Round;

use App\Game\Card\Suit;
use App\Game\Round\Direction;
use App\Tests\Game\RoundTestCase;
use PHPUnit\Framework\Attributes\TestDox;

final class PlayTest extends RoundTestCase
{
    #[TestDox('PLAY-01: a card of the same suit or rank can be played')]
    public function testMatchSuitOrRank(): void
    {
        $round = self::round(['a' => ['C9', 'H10', 'DQ', 'SK'], 'b' => ['H8']], ['C10']);

        self::assertAllowed($round, self::play('a', 'C9'));
        self::assertAllowed($round, self::play('a', 'H10'));
        self::assertForbiddenBy('PLAY-01', $round, self::play('a', 'DQ'));
    }

    #[TestDox('PLAY-02: a card cannot be played on an identical card')]
    public function testNoIdenticalCard(): void
    {
        $round = self::round(['a' => ['C10', 'H10'], 'b' => ['H8']], ['C10']);

        self::assertForbiddenBy('PLAY-02', $round, self::play('a', 'C10'));
        self::assertAllowed($round, self::play('a', 'H10'));
    }

    #[TestDox('PLAY-03: two identical cards can be played together')]
    public function testDouble(): void
    {
        $round = self::round(['a' => ['HQ', 'HQ', 'H9', 'C9', 'C9', 'C9'], 'b' => ['H8']], ['H10']);

        self::assertAllowed($round, self::play('a', 'HQ HQ'));
        self::assertForbiddenBy('PLAY-03', $round, self::play('a', 'HQ H9'));
        self::assertForbiddenBy('PLAY-03', $round, self::play('a', 'C9 C9 C9'));

        $round->play(self::play('a', 'HQ HQ'));
        self::assertSame(['H9', 'C9', 'C9', 'C9'], self::hand($round, 'a'));
        self::assertSame('HQ', $round->state()->topCard()->code());
    }

    #[TestDox('PLAY-03: the first card of a double must fit')]
    public function testDoubleNeedsFittingFirstCard(): void
    {
        $round = self::round(['a' => ['DQ', 'DQ', 'H9'], 'b' => ['H8']], ['H10']);

        self::assertForbiddenBy('PLAY-01', $round, self::play('a', 'DQ DQ'));
    }

    #[TestDox('PLAY-04: a double of 7s adds 6 cards, a double of 8s adds 2 cards')]
    public function testDoubleChain(): void
    {
        $round = self::round(['a' => ['H7', 'H7', 'H9'], 'b' => ['H8', 'H8', 'C9']], ['H10']);

        $round->play(self::play('a', 'H7 H7'));
        self::assertSame(6, $round->state()->pendingDraw);

        $round->play(self::play('b', 'H8 H8'));
        self::assertSame(8, $round->state()->pendingDraw);
    }

    #[TestDox('PLAY-04: a double of 9s keeps the direction')]
    public function testDoubleNine(): void
    {
        $round = self::round(['a' => ['H9', 'H9', 'HQ'], 'b' => ['C8'], 'c' => ['D8']], ['H10']);

        $round->play(self::play('a', 'H9 H9'));

        self::assertSame(Direction::Clockwise, $round->state()->direction);
        self::assertSame('b', $round->currentPlayerId());
    }

    #[TestDox('PLAY-04: a double of aces skips two players')]
    public function testDoubleAce(): void
    {
        $round = self::round(['a' => ['HA', 'HA', 'HQ'], 'b' => ['C8'], 'c' => ['D8'], 'd' => ['S8']], ['H10']);

        $round->play(self::play('a', 'HA HA'));

        self::assertSame('d', $round->currentPlayerId());
    }

    #[TestDox('PLAY-04: a double of jacks makes one wish')]
    public function testDoubleJack(): void
    {
        $round = self::round(['a' => ['HJ', 'HJ', 'HQ'], 'b' => ['C8']], ['H10']);

        $round->play(self::play('a', 'HJ HJ', Suit::Spades));

        self::assertSame(Suit::Spades, $round->state()->wish);
    }

    #[TestDox('PLAY-05: an open draw chain replaces the normal matching')]
    public function testChainHasPrecedence(): void
    {
        $round = self::round(['a' => ['H9', 'C7'], 'b' => ['H8']], ['H7'], pendingDraw: 3);

        self::assertForbiddenBy('CHAIN-02', $round, self::play('a', 'H9'));
        self::assertAllowed($round, self::play('a', 'C7'));
    }

    #[TestDox('PLAY-05: an open wish replaces the normal matching')]
    public function testWishHasPrecedence(): void
    {
        $round = self::round(['a' => ['C9', 'SQ'], 'b' => ['H8']], ['CJ'], wish: Suit::Spades);

        self::assertForbiddenBy('JACK-03', $round, self::play('a', 'C9'));
        self::assertAllowed($round, self::play('a', 'SQ'));
    }
}
