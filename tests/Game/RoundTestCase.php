<?php

namespace App\Tests\Game;

use App\Game\Card\Card;
use App\Game\Card\Suit;
use App\Game\Round\Call;
use App\Game\Round\Direction;
use App\Game\Round\IllegalMove;
use App\Game\Round\Play;
use App\Game\Round\PlayerState;
use App\Game\Round\Round;
use App\Game\Round\RoundState;
use App\Game\Rule\RuleBook;
use PHPUnit\Framework\TestCase;
use Random\Engine\Xoshiro256StarStar;
use Random\Randomizer;

/**
 * Builds rounds in a known state. Cards are written as codes: "H7" is Herz 7, "CJ" is Kreuz Bube.
 * Test names start with the rule ID from Game-Rules.md. RuleCoverageTest checks that each rule has a test.
 */
abstract class RoundTestCase extends TestCase
{
    /**
     * @param array<string, list<string>> $hands       player ID => card codes, in seating order
     * @param list<string>                $discardPile bottom to top
     * @param list<string>                $drawPile    bottom to top
     */
    protected static function round(
        array $hands,
        array $discardPile,
        array $drawPile = ['S7', 'S8', 'S9', 'S10', 'SQ', 'SK'],
        string $current = 'a',
        int $pendingDraw = 0,
        ?Suit $wish = null,
        Direction $direction = Direction::Clockwise,
    ): Round {
        $players = [];
        foreach ($hands as $id => $codes) {
            $players[] = new PlayerState($id, Card::listFromCodes(...$codes));
        }
        $state = new RoundState(
            players: $players,
            drawPile: Card::listFromCodes(...$drawPile),
            discardPile: Card::listFromCodes(...$discardPile),
            current: 0,
            direction: $direction,
            pendingDraw: $pendingDraw,
            wish: $wish,
        );
        $state->current = $state->indexOf($current);

        return new Round($state, RuleBook::standard(), self::randomizer());
    }

    protected static function randomizer(): Randomizer
    {
        return new Randomizer(new Xoshiro256StarStar(42));
    }

    protected static function play(string $playerId, string $codes, ?Suit $wish = null, Call $call = Call::None): Play
    {
        return new Play($playerId, Card::listFromCodes(...explode(' ', $codes)), $wish, $call);
    }

    protected static function assertAllowed(Round $round, Play $play): void
    {
        $illegal = $round->check($play);
        self::assertNull($illegal, $illegal?->getMessage() ?? '');
    }

    protected static function assertForbiddenBy(string $ruleId, Round $round, Play $play): void
    {
        $illegal = $round->check($play);
        self::assertInstanceOf(IllegalMove::class, $illegal, 'The play should be forbidden.');
        self::assertSame($ruleId, $illegal->ruleId, $illegal->getMessage());
    }

    /**
     * @return list<string>
     */
    protected static function hand(Round $round, string $playerId): array
    {
        return array_map(static fn (Card $card): string => $card->code(), $round->state()->player($playerId)->hand);
    }

    protected static function handSize(Round $round, string $playerId): int
    {
        return $round->state()->player($playerId)->handSize();
    }
}
