<?php

namespace App\Game\Round;

use App\Game\Card\Card;
use App\Game\Card\Deck;
use App\Game\Card\Rank;
use App\Game\Card\Suit;
use App\Game\Rule\RuleBook;
use Random\Randomizer;

/**
 * Plays one round of Miaumiau. Rule IDs refer to Game-Rules.md.
 */
final class Round
{
    public const int MIN_PLAYERS = 2;
    public const int MAX_PLAYERS = 6;
    public const int HAND_SIZE = 7;
    public const int FALSE_CALL_PENALTY = 3;
    public const int FORGOTTEN_CALL_PENALTY = 1;

    /** @var list<RoundEvent> */
    private array $events = [];

    public function __construct(
        private readonly RoundState $state,
        private readonly RuleBook $rules,
        private readonly Randomizer $randomizer,
    ) {
    }

    /**
     * SETUP-02 to SETUP-04.
     *
     * @param list<string> $playerIds in seating order, clockwise
     */
    public static function deal(array $playerIds, int $startIndex, RuleBook $rules, Randomizer $randomizer): self
    {
        $count = \count($playerIds);
        if ($count < self::MIN_PLAYERS || $count > self::MAX_PLAYERS) {
            throw new \InvalidArgumentException(\sprintf('SETUP-02: a round needs %d to %d players, %d given.', self::MIN_PLAYERS, self::MAX_PLAYERS, $count));
        }
        if (\count(array_unique($playerIds)) !== $count) {
            throw new \InvalidArgumentException('Player IDs must be unique.');
        }
        if ($startIndex < 0 || $startIndex >= $count) {
            throw new \InvalidArgumentException('The start index is out of range.');
        }

        $deck = $randomizer->shuffleArray(Deck::doubleSkat());
        $players = [];
        foreach ($playerIds as $id) {
            $players[] = new PlayerState($id, array_splice($deck, 0, self::HAND_SIZE));
        }
        $startCard = array_pop($deck);

        $round = new self(new RoundState($players, $deck, [$startCard], $startIndex), $rules, $randomizer);
        $round->applyStartCard();

        return $round;
    }

    public function state(): RoundState
    {
        return $this->state;
    }

    public function isFinished(): bool
    {
        return $this->state->isFinished();
    }

    public function result(): ?RoundResult
    {
        return $this->state->result;
    }

    public function currentPlayerId(): string
    {
        return $this->state->currentPlayer()->id;
    }

    /**
     * JACK-05: the first player has to wish a suit before playing or drawing.
     */
    public function needsStartWish(): bool
    {
        return $this->state->startWishPending && !$this->state->isFinished();
    }

    public function wishStartSuit(string $playerId, Suit $suit): void
    {
        if (!$this->needsStartWish()) {
            throw new IllegalMove('JACK-05', 'There is no start card jack to wish for.');
        }
        if ($playerId !== $this->currentPlayerId()) {
            throw new IllegalMove('TURN-03', 'It is not this player\'s turn.');
        }

        $this->state->startWishPending = false;
        $this->state->wish = $suit;
        $this->record(RoundEvent::COLOR_WISHED, $playerId, ['suit' => $suit->value], 'JACK-05');
    }

    /**
     * Returns the events since the last call and clears them.
     *
     * @return list<RoundEvent>
     */
    public function releaseEvents(): array
    {
        $events = $this->events;
        $this->events = [];

        return $events;
    }

    /**
     * Returns the reason why the play is not allowed, or null when it is.
     */
    public function check(Play $play): ?IllegalMove
    {
        if ($this->state->isFinished()) {
            return new IllegalMove('END-01', 'The round is over.');
        }
        if (null === $play->playerId || $play->playerId !== $this->currentPlayerId()) {
            return new IllegalMove('TURN-03', 'It is not this player\'s turn.');
        }
        if ($this->state->startWishPending) {
            return new IllegalMove('JACK-05', 'Wish a suit first.');
        }
        if (!$this->state->player($play->playerId)->holds($play->cards)) {
            return new IllegalMove('TURN-03', 'The player does not hold these cards.');
        }
        $violation = $this->rules->findViolation($this->state, $play);

        return null === $violation ? null : new IllegalMove(...$violation);
    }

    /**
     * All card combinations the player can legally play now, for bots and the user interface.
     *
     * @return list<list<Card>>
     */
    public function legalPlays(string $playerId): array
    {
        $plays = [];
        $seen = [];
        foreach ($this->state->player($playerId)->hand as $card) {
            if (isset($seen[$card->code()])) {
                continue;
            }
            $seen[$card->code()] = true;
            // Any suit works here: the wished suit does not change whether the jack can be played.
            $wish = $card->is(Rank::Jack) ? Suit::Clubs : null;
            foreach ([[$card], [$card, $card]] as $cards) {
                if (null === $this->check(new Play($playerId, $cards, $wish))) {
                    $plays[] = $cards;
                }
            }
        }

        return $plays;
    }

    public function play(Play $play): void
    {
        $illegal = $this->check($play);
        if (null !== $illegal) {
            throw $illegal;
        }

        $player = $this->state->player((string) $play->playerId);
        $player->remove($play->cards);
        array_push($this->state->discardPile, ...$play->cards);
        $this->state->wish = null;
        $this->record(RoundEvent::CARDS_PLAYED, $player->id, ['cards' => $this->codes($play->cards)]);

        $outcome = $this->rules->outcomeOf($play);
        // A wish only counts when the round goes on, so it is applied after the end check.
        $wish = $outcome->wish;
        $outcome->wish = null;
        $this->applyOutcome($outcome, $player->id);
        $this->handleCall($player, $play->call);

        if ($player->hasEmptyHand()) {
            if ($this->state->isChainOpen()) {
                // END-02: the round goes on until the chain is drawn.
                $player->reachedZeroAt = ++$this->state->zeroSequence;
            } else {
                $this->endRound($player->id, $this->rules->finishMultiplier($play), 'END-01');

                return;
            }
        }

        if (null !== $wish) {
            $wishOnly = new TurnOutcome();
            $wishOnly->wish = $wish;
            $this->applyOutcome($wishOnly, $player->id);
        }

        $this->advance($outcome->skips);
        $this->resolveEmptyHandTurns();
    }

    /**
     * DRAW-01, DRAW-02 and CHAIN-04.
     */
    public function draw(string $playerId): void
    {
        if ($this->state->isFinished()) {
            throw new IllegalMove('END-01', 'The round is over.');
        }
        if ($playerId !== $this->currentPlayerId()) {
            throw new IllegalMove('TURN-03', 'It is not this player\'s turn.');
        }
        if ($this->state->startWishPending) {
            throw new IllegalMove('JACK-05', 'Wish a suit first.');
        }

        $this->drawForCurrentPlayer();
    }

    /**
     * ONLINE-02: when the time is up, the player draws. A missing start wish becomes the suit of the jack (JACK-05).
     */
    public function timeout(string $playerId): void
    {
        if ($this->needsStartWish() && $playerId === $this->currentPlayerId()) {
            $this->wishStartSuit($playerId, $this->state->topCard()->suit);
        }
        $this->draw($playerId);
    }

    /**
     * ONLINE-03 and ONLINE-04.
     */
    public function leave(string $playerId): void
    {
        if ($this->state->isFinished()) {
            return;
        }

        $player = $this->state->player($playerId);
        if (!$player->active) {
            return;
        }
        $wasOnTurn = $playerId === $this->currentPlayerId();
        $player->active = false;
        array_push($this->state->drawPile, ...$player->hand);
        $player->hand = [];
        $player->reachedZeroAt = null;
        $this->state->drawPile = $this->randomizer->shuffleArray($this->state->drawPile);
        $this->record(RoundEvent::PLAYER_LEFT, $playerId, [], 'ONLINE-03');

        $remaining = $this->state->activePlayers();
        if (1 === \count($remaining)) {
            $this->endRound($remaining[0]->id, 1, 'ONLINE-04');

            return;
        }
        if ($wasOnTurn) {
            $this->state->current = $this->nextActiveIndex($this->state->current);
            $this->resolveEmptyHandTurns();
        }
    }

    private function applyStartCard(): void
    {
        $top = $this->state->topCard();
        $this->record(RoundEvent::START_CARD, $this->currentPlayerId(), ['card' => $top->code()], 'SETUP-04');

        // Play::startCard() has no wish. The first player wishes instead (JACK-05).
        $this->state->startWishPending = $top->is(Rank::Jack);
        $outcome = $this->rules->outcomeOf(Play::startCard($top));
        $this->applyOutcome($outcome);
        if ($outcome->skips > 0) {
            // The start card acts as if the player before the first player had played it.
            $this->state->current = $this->previousActiveIndex($this->state->current);
            $this->advance($outcome->skips);
        }
    }

    private function applyOutcome(TurnOutcome $outcome, ?string $playerId = null): void
    {
        if ($outcome->penalty > 0) {
            $this->state->pendingDraw += $outcome->penalty;
        }
        // DIR-02: with two players the direction does not matter.
        if (1 === $outcome->reversals % 2 && \count($this->state->activePlayers()) > 2) {
            $this->state->direction = $this->state->direction->reversed();
            $this->record(RoundEvent::DIRECTION_CHANGED, null, ['direction' => $this->state->direction->name], 'DIR-01');
        }
        if (null !== $outcome->wish) {
            $this->state->wish = $outcome->wish;
            $this->record(RoundEvent::COLOR_WISHED, $playerId, ['suit' => $outcome->wish->value], 'JACK-02');
        }
    }

    /**
     * CALL-01 to CALL-03.
     */
    private function handleCall(PlayerState $player, Call $call): void
    {
        $required = match ($player->handSize()) {
            0 => Call::MauMau,
            1 => Call::Mau,
            default => Call::None,
        };

        if (Call::None !== $call) {
            $this->record(RoundEvent::CALLED, $player->id, ['call' => $call->value]);
        }
        if (Call::None !== $call && $call !== $required) {
            $this->drawCards($player, self::FALSE_CALL_PENALTY, 'CALL-03');
        } elseif (Call::None === $call && Call::None !== $required) {
            $this->drawCards($player, self::FORGOTTEN_CALL_PENALTY, Call::Mau === $required ? 'CALL-01' : 'CALL-02');
        }
    }

    private function drawForCurrentPlayer(): void
    {
        $player = $this->state->currentPlayer();

        if (!$this->state->isChainOpen()) {
            $this->drawCards($player, 1, 'DRAW-01');
            $this->advance(0);

            return;
        }

        $penalty = $this->state->pendingDraw;
        $this->state->pendingDraw = 0;
        $this->drawCards($player, $penalty, 'CHAIN-04');

        // END-02 and END-03: when the chain ends, the first player who got rid of all cards wins.
        $finishers = array_filter($this->state->activePlayers(), static fn (PlayerState $p): bool => $p->hasEmptyHand());
        if ([] !== $finishers) {
            usort($finishers, static fn (PlayerState $a, PlayerState $b): int => ($a->reachedZeroAt ?? \PHP_INT_MAX) <=> ($b->reachedZeroAt ?? \PHP_INT_MAX));
            $this->endRound($finishers[0]->id, 1, \count($finishers) > 1 ? 'END-03' : 'END-02');

            return;
        }

        $this->advance(0);
        $this->resolveEmptyHandTurns();
    }

    /**
     * END-02: when the chain comes back to a player without cards, that player has to draw it.
     */
    private function resolveEmptyHandTurns(): void
    {
        while (!$this->state->isFinished() && $this->state->currentPlayer()->hasEmptyHand() && $this->state->isChainOpen()) {
            $this->drawForCurrentPlayer();
        }
    }

    /**
     * DRAW-03 and DRAW-04.
     */
    private function drawCards(PlayerState $player, int $count, string $ruleId): void
    {
        $drawn = [];
        for ($i = 0; $i < $count; ++$i) {
            if ([] === $this->state->drawPile) {
                $this->refillDrawPile();
            }
            $card = array_pop($this->state->drawPile);
            if (null === $card) {
                break;
            }
            $drawn[] = $card;
        }

        $player->take($drawn);
        $this->record(RoundEvent::CARDS_DRAWN, $player->id, ['count' => \count($drawn), 'requested' => $count], $ruleId);
    }

    private function refillDrawPile(): void
    {
        $top = array_pop($this->state->discardPile);
        $this->state->drawPile = $this->randomizer->shuffleArray($this->state->discardPile);
        $this->state->discardPile = [$top];
    }

    /**
     * Moves the turn to the next player. Each skip (SKIP-01, SKIP-02) takes one turn from the next player
     * after the acting player. With two players, both skips of a double ace hit the opponent, who then
     * misses two turns.
     */
    private function advance(int $skips): void
    {
        $actor = $this->state->current;
        $others = [];
        for ($index = $this->nextActiveIndex($actor); $index !== $actor && !\in_array($index, $others, true); $index = $this->nextActiveIndex($index)) {
            $others[] = $index;
        }
        for ($i = 0; $i < $skips && [] !== $others; ++$i) {
            $id = $this->state->players[$others[$i % \count($others)]]->id;
            $this->state->skips[$id] = ($this->state->skips[$id] ?? 0) + 1;
        }

        $index = $actor;
        while (true) {
            $index = $this->nextActiveIndex($index);
            $id = $this->state->players[$index]->id;
            if (($this->state->skips[$id] ?? 0) === 0 || $index === $actor) {
                break;
            }
            if (0 === --$this->state->skips[$id]) {
                unset($this->state->skips[$id]);
            }
            $this->record(RoundEvent::PLAYER_SKIPPED, $id, [], 'SKIP-01');
        }

        $this->state->current = $index;
    }

    private function nextActiveIndex(int $from): int
    {
        return $this->stepActive($from, $this->state->direction->value);
    }

    private function previousActiveIndex(int $from): int
    {
        return $this->stepActive($from, -$this->state->direction->value);
    }

    private function stepActive(int $from, int $step): int
    {
        $count = \count($this->state->players);
        $index = $from;
        for ($i = 0; $i < $count; ++$i) {
            $index = ($index + $step + $count) % $count;
            if ($this->state->players[$index]->active) {
                return $index;
            }
        }

        throw new \LogicException('There is no active player.');
    }

    /**
     * SCORE-02.
     */
    private function endRound(string $winnerId, int $multiplier, string $ruleId): void
    {
        $points = [];
        foreach ($this->state->activePlayers() as $player) {
            $points[$player->id] = $player->id === $winnerId ? 0 : $player->handPoints() * $multiplier;
        }

        $this->state->result = new RoundResult($winnerId, $multiplier, $points);
        $this->record(RoundEvent::ROUND_ENDED, $winnerId, ['multiplier' => $multiplier, 'penaltyPoints' => $points], $ruleId);
    }

    /**
     * @param array<string, mixed> $data
     */
    private function record(string $type, ?string $playerId, array $data = [], ?string $ruleId = null): void
    {
        $this->events[] = new RoundEvent($type, $playerId, $data, $ruleId);
    }

    /**
     * @param list<Card> $cards
     *
     * @return list<string>
     */
    private function codes(array $cards): array
    {
        return array_map(static fn (Card $card): string => $card->code(), $cards);
    }
}
