<?php

namespace App\Tests\Game\Round;

use App\Game\Round\Direction;
use App\Tests\Game\RoundTestCase;
use PHPUnit\Framework\Attributes\TestDox;

final class DirectionAndSkipTest extends RoundTestCase
{
    #[TestDox('DIR-01: a 9 reverses the direction')]
    public function testReverse(): void
    {
        $round = self::round(['a' => ['H9', 'HQ'], 'b' => ['C8'], 'c' => ['D8']], ['H10']);

        $round->play(self::play('a', 'H9'));

        self::assertSame(Direction::CounterClockwise, $round->state()->direction);
        self::assertSame('c', $round->currentPlayerId());
    }

    #[TestDox('DIR-02: with two players a 9 has no effect')]
    public function testReverseWithTwoPlayers(): void
    {
        $round = self::round(['a' => ['H9', 'HQ'], 'b' => ['C8']], ['H10']);

        $round->play(self::play('a', 'H9'));

        self::assertSame(Direction::Clockwise, $round->state()->direction);
        self::assertSame('b', $round->currentPlayerId());
    }

    #[TestDox('SKIP-01: an ace skips the next player')]
    public function testSkip(): void
    {
        $round = self::round(['a' => ['HA', 'HQ'], 'b' => ['C8'], 'c' => ['D8']], ['H10']);

        $round->play(self::play('a', 'HA'));

        self::assertSame('c', $round->currentPlayerId());
    }

    #[TestDox('SKIP-01: an ace skips in the current direction')]
    public function testSkipCounterClockwise(): void
    {
        $round = self::round(['a' => ['HA', 'HQ'], 'b' => ['C8'], 'c' => ['D8'], 'd' => ['S8']], ['H10'], direction: Direction::CounterClockwise);

        $round->play(self::play('a', 'HA'));

        self::assertSame('c', $round->currentPlayerId());
    }

    #[TestDox('SKIP-02: a double ace skips the next two players')]
    public function testDoubleSkip(): void
    {
        $round = self::round(['a' => ['HA', 'HA', 'HQ'], 'b' => ['C8'], 'c' => ['D8'], 'd' => ['S8']], ['H10']);

        $round->play(self::play('a', 'HA HA'));

        self::assertSame('d', $round->currentPlayerId());
    }

    #[TestDox('SKIP-02: with two players a double ace makes the opponent skip twice')]
    public function testDoubleSkipWithTwoPlayers(): void
    {
        $round = self::round(['a' => ['HA', 'HA', 'HQ', 'HK', 'H9'], 'b' => ['C8']], ['H10']);

        $round->play(self::play('a', 'HA HA'));
        self::assertSame('a', $round->currentPlayerId());

        $round->play(self::play('a', 'HQ'));
        self::assertSame('a', $round->currentPlayerId());

        $round->play(self::play('a', 'HK'));
        self::assertSame('b', $round->currentPlayerId());
    }

    #[TestDox('SKIP-03: a skipped player cannot pass the skip on with an ace')]
    public function testNoCounter(): void
    {
        $round = self::round(['a' => ['HA', 'HQ'], 'b' => ['CA', 'C8'], 'c' => ['D8']], ['H10']);

        $round->play(self::play('a', 'HA'));

        self::assertForbiddenBy('TURN-03', $round, self::play('b', 'CA'));
        self::assertSame('c', $round->currentPlayerId());
    }

    #[TestDox('SKIP-04: with two players the player of an ace plays again')]
    public function testSkipWithTwoPlayers(): void
    {
        $round = self::round(['a' => ['HA', 'HQ', 'HK'], 'b' => ['C8']], ['H10']);

        $round->play(self::play('a', 'HA'));

        self::assertSame('a', $round->currentPlayerId());
    }
}
