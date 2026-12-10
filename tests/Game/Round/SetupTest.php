<?php

namespace App\Tests\Game\Round;

use App\Game\Card\Card;
use App\Game\Card\Deck;
use App\Game\Card\Rank;
use App\Game\Card\Suit;
use App\Game\Round\Direction;
use App\Game\Round\Round;
use App\Game\Rule\RuleBook;
use App\Tests\Game\RoundTestCase;
use PHPUnit\Framework\Attributes\TestDox;
use Random\Engine\Xoshiro256StarStar;
use Random\Randomizer;

final class SetupTest extends RoundTestCase
{
    #[TestDox('SETUP-01: the deck has 64 cards, each card twice')]
    public function testDeck(): void
    {
        $deck = Deck::doubleSkat();
        self::assertCount(64, $deck);

        $counts = array_count_values(array_map(static fn (Card $card): string => $card->code(), $deck));
        self::assertCount(32, $counts);
        self::assertSame([2], array_values(array_unique($counts)));
    }

    #[TestDox('SETUP-02: a round has 2 to 6 players')]
    public function testPlayerCount(): void
    {
        Round::deal(['a', 'b'], 0, RuleBook::standard(), self::randomizer());
        Round::deal(['a', 'b', 'c', 'd', 'e', 'f'], 0, RuleBook::standard(), self::randomizer());

        $this->expectException(\InvalidArgumentException::class);
        Round::deal(['a', 'b', 'c', 'd', 'e', 'f', 'g'], 0, RuleBook::standard(), self::randomizer());
    }

    #[TestDox('SETUP-02: a round cannot have only one player')]
    public function testSinglePlayerIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Round::deal(['a'], 0, RuleBook::standard(), self::randomizer());
    }

    #[TestDox('SETUP-03: each player gets 7 cards')]
    public function testDealing(): void
    {
        $round = Round::deal(['a', 'b', 'c'], 0, RuleBook::standard(), self::randomizer());

        foreach (['a', 'b', 'c'] as $id) {
            self::assertSame(7, self::handSize($round, $id));
        }
        self::assertCount(64 - 21 - 1, $round->state()->drawPile);
        self::assertCount(1, $round->state()->discardPile);
    }

    #[TestDox('SETUP-04: a 7 as start card makes the first player face a chain of 3')]
    public function testStartCardSeven(): void
    {
        $round = self::dealWithStartCard(Rank::Seven);

        self::assertSame(3, $round->state()->pendingDraw);
        self::assertSame('a', $round->currentPlayerId());
    }

    #[TestDox('SETUP-04: an 8 as start card makes the first player face a chain of 1')]
    public function testStartCardEight(): void
    {
        self::assertSame(1, self::dealWithStartCard(Rank::Eight)->state()->pendingDraw);
    }

    #[TestDox('SETUP-04: a 9 as start card reverses the direction, the first player still starts')]
    public function testStartCardNine(): void
    {
        $round = self::dealWithStartCard(Rank::Nine);

        self::assertSame(Direction::CounterClockwise, $round->state()->direction);
        self::assertSame('a', $round->currentPlayerId());
    }

    #[TestDox('SETUP-04: an ace as start card skips the first player')]
    public function testStartCardAce(): void
    {
        self::assertSame('b', self::dealWithStartCard(Rank::Ace)->currentPlayerId());
    }

    #[TestDox('JACK-05: with a jack as start card, the first player wishes a suit and has to serve it')]
    public function testStartCardJack(): void
    {
        $round = self::dealWithStartCard(Rank::Jack);

        self::assertTrue($round->needsStartWish());
        self::assertSame([], $round->legalPlays('a'));
        $this->assertThrowsRule('JACK-05', static fn () => $round->draw('a'));
        $this->assertThrowsRule('TURN-03', static fn () => $round->wishStartSuit('b', Suit::Hearts));

        $round->wishStartSuit('a', Suit::Hearts);

        self::assertFalse($round->needsStartWish());
        self::assertSame(Suit::Hearts, $round->state()->wish);
        foreach ($round->legalPlays('a') as $cards) {
            self::assertSame(Suit::Hearts, $cards[0]->suit);
            self::assertNotSame(Rank::Jack, $cards[0]->rank);
        }
    }

    #[TestDox('JACK-05: when the time is up, the suit of the start jack is wished and the player draws')]
    public function testStartCardJackTimeout(): void
    {
        $round = self::dealWithStartCard(Rank::Jack);
        $jackSuit = $round->state()->topCard()->suit;

        $round->timeout('a');

        self::assertSame($jackSuit, $round->state()->wish);
        self::assertSame(8, self::handSize($round, 'a'));
        self::assertSame('b', $round->currentPlayerId());
    }

    private function assertThrowsRule(string $ruleId, callable $action): void
    {
        try {
            $action();
            self::fail('Expected an IllegalMove.');
        } catch (\App\Game\Round\IllegalMove $e) {
            self::assertSame($ruleId, $e->ruleId);
        }
    }

    #[TestDox('SETUP-06: ranks are ordered 7 < 8 < 9 < 10 < Bube < Dame < König < As')]
    public function testRankOrder(): void
    {
        $strengths = array_map(static fn (Rank $rank): int => $rank->strength(), [
            Rank::Seven, Rank::Eight, Rank::Nine, Rank::Ten, Rank::Jack, Rank::Queen, Rank::King, Rank::Ace,
        ]);

        self::assertSame(range(1, 8), $strengths);
    }

    private static function dealWithStartCard(Rank $rank): Round
    {
        for ($seed = 1; $seed < 1000; ++$seed) {
            $round = Round::deal(['a', 'b', 'c'], 0, RuleBook::standard(), new Randomizer(new Xoshiro256StarStar($seed)));
            if ($round->state()->discardPile[0]->is($rank)) {
                return $round;
            }
        }

        self::fail('No seed found that deals this start card.');
    }
}
