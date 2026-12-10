<?php

namespace App\Tests\Game\Round;

use App\Game\Card\Suit;
use App\Game\Round\Call;
use App\Tests\Game\RoundTestCase;
use PHPUnit\Framework\Attributes\TestDox;

final class JackTest extends RoundTestCase
{
    #[TestDox('JACK-01: a jack can be played on any card')]
    public function testJackIsWild(): void
    {
        $round = self::round(['a' => ['CJ', 'D9'], 'b' => ['C8']], ['H10']);

        self::assertAllowed($round, self::play('a', 'CJ', Suit::Diamonds));
    }

    #[TestDox('JACK-02: a jack needs a wished suit, its own suit is allowed')]
    public function testWishRequired(): void
    {
        $round = self::round(['a' => ['CJ', 'D9'], 'b' => ['C8']], ['H10']);

        self::assertForbiddenBy('JACK-02', $round, self::play('a', 'CJ'));
        self::assertAllowed($round, self::play('a', 'CJ', Suit::Clubs));
    }

    #[TestDox('JACK-02: a jack as last card needs no wish')]
    public function testNoWishOnLastCard(): void
    {
        $round = self::round(['a' => ['CJ'], 'b' => ['C8']], ['H10']);

        self::assertAllowed($round, self::play('a', 'CJ', call: Call::MauMau));
    }

    #[TestDox('JACK-02: a jack that ends the round makes no wish')]
    public function testNoWishWhenRoundEnds(): void
    {
        $round = self::round(['a' => ['CJ'], 'b' => ['C8']], ['H10']);

        $round->play(self::play('a', 'CJ', Suit::Hearts, Call::MauMau));

        self::assertTrue($round->isFinished());
        self::assertNull($round->state()->wish);
        foreach ($round->releaseEvents() as $event) {
            self::assertNotSame(\App\Game\Round\RoundEvent::COLOR_WISHED, $event->type);
        }
    }

    #[TestDox('JACK-02: a jack with a forgotten "Mau Mau" keeps its wish, because the round goes on')]
    public function testWishWhenMauMauForgotten(): void
    {
        $round = self::round(['a' => ['CJ'], 'b' => ['C8']], ['H10']);

        $round->play(self::play('a', 'CJ', Suit::Hearts));

        self::assertFalse($round->isFinished());
        self::assertSame(Suit::Hearts, $round->state()->wish);
    }

    #[TestDox('JACK-03: the wished suit must be played')]
    public function testServeWish(): void
    {
        $round = self::round(['a' => ['H9', 'C9', 'CJ'], 'b' => ['C8']], ['DJ'], wish: Suit::Hearts);

        self::assertAllowed($round, self::play('a', 'H9'));
        self::assertForbiddenBy('JACK-03', $round, self::play('a', 'C9'));

        $round->play(self::play('a', 'H9'));
        self::assertNull($round->state()->wish);
    }

    #[TestDox('JACK-03: the wish stays until someone serves it')]
    public function testWishStays(): void
    {
        $round = self::round(['a' => ['HJ', 'HQ'], 'b' => ['C8', 'D9'], 'c' => ['S8', 'S9']], ['H10']);

        $round->play(self::play('a', 'HJ', Suit::Spades));
        $round->draw('b');

        self::assertSame(Suit::Spades, $round->state()->wish);
        self::assertSame('c', $round->currentPlayerId());
        self::assertAllowed($round, self::play('c', 'S9'));
    }

    #[TestDox('JACK-04: a jack cannot be played on a jack of another player')]
    public function testNoJackOnJack(): void
    {
        $round = self::round(['a' => ['HJ', 'HQ'], 'b' => ['C8']], ['DJ'], wish: Suit::Hearts);

        self::assertForbiddenBy('JACK-04', $round, self::play('a', 'HJ', Suit::Clubs));
    }

    #[TestDox('JACK-04: a player can play a double of jacks')]
    public function testOwnDoubleJack(): void
    {
        $round = self::round(['a' => ['HJ', 'HJ', 'HQ'], 'b' => ['C8']], ['H10']);

        self::assertAllowed($round, self::play('a', 'HJ HJ', Suit::Clubs));
    }
}
