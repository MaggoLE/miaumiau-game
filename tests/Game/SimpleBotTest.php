<?php

namespace App\Tests\Game;

use App\Game\Bot\SimpleBot;
use App\Game\Card\Suit;
use App\Game\Round\Round;
use App\Game\Rule\RuleBook;
use Random\Engine\Xoshiro256StarStar;
use Random\Randomizer;

final class SimpleBotTest extends RoundTestCase
{
    public function testBotsFinishRoundsWithLegalMoves(): void
    {
        for ($seed = 1; $seed <= 60; ++$seed) {
            $randomizer = new Randomizer(new Xoshiro256StarStar($seed));
            $players = \array_slice(['a', 'b', 'c', 'd', 'e', 'f'], 0, 2 + $seed % 5);
            $round = Round::deal($players, 0, RuleBook::standard(), $randomizer);
            $bot = new SimpleBot($randomizer);

            for ($move = 0; $move < 5000 && !$round->isFinished(); ++$move) {
                $playerId = $round->currentPlayerId();
                $decision = $bot->decide($round, $playerId);
                match (true) {
                    null !== $decision->startWish => $round->wishStartSuit($playerId, $decision->startWish),
                    null !== $decision->play => $round->play($decision->play),
                    default => $round->draw($playerId),
                };
            }

            self::assertTrue($round->isFinished(), \sprintf('Seed %d: the round did not end.', $seed));
        }
    }

    public function testBotExtendsAChain(): void
    {
        $round = self::round(['a' => ['S7', 'DQ'], 'b' => ['D9']], ['C7'], pendingDraw: 3);

        $decision = new SimpleBot(self::randomizer())->decide($round, 'a');

        self::assertSame('S7', $decision->play?->first()->code());
    }

    public function testBotWishesItsMostFrequentSuit(): void
    {
        $round = self::round(['a' => ['CJ', 'H7', 'H9', 'SK'], 'b' => ['D9']], ['DA']);

        $decision = new SimpleBot(self::randomizer())->decide($round, 'a');

        // Diamonds is not in the hand, so the bot plays the jack and wishes hearts.
        self::assertSame('CJ', $decision->play?->first()->code());
        self::assertSame(Suit::Hearts, $decision->play?->wish);
    }

    public function testBotSaysMau(): void
    {
        $round = self::round(['a' => ['H9', 'SK'], 'b' => ['D9']], ['H10']);

        $decision = new SimpleBot(self::randomizer())->decide($round, 'a');

        self::assertSame(\App\Game\Round\Call::Mau, $decision->play?->call);
    }
}
