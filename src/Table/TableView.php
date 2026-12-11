<?php

namespace App\Table;

use App\Account\AvatarView;
use App\Entity\Game;
use App\Game\Card\Card;
use App\Game\Card\Rank;
use App\Game\Card\Suit;
use App\Game\GameMatch\MatchMode;
use App\Game\GameMatch\MatchSettings;
use App\Game\Round\Direction;
use App\Repository\UserRepository;
use Psr\Clock\ClockInterface;

/**
 * Prepares what one player sees at the table. Other players' hands are reduced to their size.
 */
final readonly class TableView
{
    public const array SUIT_SYMBOLS = ['C' => '♣', 'S' => '♠', 'H' => '♥', 'D' => '♦'];
    private const array RANK_SHORT = ['7' => '7', '8' => '8', '9' => '9', '10' => '10', 'J' => 'B', 'Q' => 'D', 'K' => 'K', 'A' => 'A'];

    public function __construct(
        private ClockInterface $clock,
        private UserRepository $users,
        private AvatarView $avatars,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function build(Game $game, string $viewerId): array
    {
        $match = $game->getMatch();
        $round = $match->currentRound();
        \assert(null !== $round);
        $state = $round->state();
        $result = $round->result();
        $myTurn = !$round->isFinished() && $round->currentPlayerId() === $viewerId;

        $avatars = $this->seatAvatars($game);
        $absences = $game->getAbsences();
        $now = $this->clock->now();
        $seats = [];
        foreach ($state->players as $player) {
            $seats[] = [
                'avatar' => $avatars[$player->id] ?? $this->avatars->forGuest(),
                'id' => $player->id,
                'name' => $game->seatName($player->id),
                'bot' => $game->isBot($player->id),
                'guest' => $game->isGuest($player->id),
                'me' => $player->id === $viewerId,
                'cards' => $player->handSize(),
                'current' => !$round->isFinished() && $round->currentPlayerId() === $player->id,
                'active' => $player->active,
                'total' => $match->totals()[$player->id] ?? 0,
                'skips' => $state->skips[$player->id] ?? 0,
                // ONLINE-03: seconds left of the grace period of a seat without connection
                'graceLeft' => isset($absences[$player->id]) && $player->active
                    ? max(0, MatchSettings::RECONNECT_GRACE_PERIOD - ($now->getTimestamp() - $absences[$player->id]->getTimestamp()))
                    : null,
                // When the round is over, everyone shows their cards.
                'revealed' => $round->isFinished() ? $this->sortedCards($player->hand) : null,
            ];
        }

        return [
            'gameId' => (string) $game->getId(),
            'version' => $game->getVersion(),
            'seats' => $seats,
            'hand' => $this->hand($round->state()->player($viewerId)->hand, $myTurn && !$round->needsStartWish() ? $round->legalPlays($viewerId) : []),
            'myTurn' => $myTurn,
            'needsStartWish' => $myTurn && $round->needsStartWish(),
            'botTurn' => !$round->isFinished() && $game->isBot($round->currentPlayerId()),
            'currentName' => $round->isFinished() ? null : $game->seatName($round->currentPlayerId()),
            'deadline' => $game->getTurnDeadline()?->format('Uv'),
            'botMoveAt' => $game->getBotMoveAt()?->format('Uv'),
            // The browser compares its clock with this time, so that a wrong clock does not move the deadlines.
            'serverNow' => $now->format('Uv'),
            // ONLINE-03: the browsers ask the server to check the connections, at tables with several humans
            'checksConnections' => !$match->isOver() && MatchSettings::eliminatesOnLostConnection($game->humanCount()),
            'timeLimit' => $match->settings->turnTimeLimit,
            'top' => $this->card($state->topCard()),
            'drawPile' => \count($state->drawPile),
            'pendingDraw' => $state->pendingDraw,
            'wish' => null === $state->wish ? null : ['symbol' => self::SUIT_SYMBOLS[$state->wish->value], 'label' => $state->wish->label(), 'red' => $this->isRed($state->wish)],
            'clockwise' => Direction::Clockwise === $state->direction,
            'suits' => array_map(fn (Suit $suit): array => ['value' => $suit->value, 'symbol' => self::SUIT_SYMBOLS[$suit->value], 'label' => $suit->label(), 'red' => $this->isRed($suit)], Suit::cases()),
            'log' => array_map(
                fn (array $entry): array => $entry + ['time' => null === $entry['seconds'] ? null : $this->duration($entry['seconds'])],
                array_reverse($game->getLog()),
            ),
            'roundClock' => $this->roundClock($game),
            'notices' => $this->notices($game, $viewerId),
            'departures' => array_map(
                fn (array $departure): string => $this->departureText($game, $departure),
                $game->getDepartures(),
            ),
            'result' => null === $result ? null : [
                'winner' => $game->seatName($result->winnerId),
                'iWon' => $result->winnerId === $viewerId,
                'multiplier' => $result->multiplier,
                'points' => array_map(
                    fn (string $id): array => [
                        'name' => $game->seatName($id),
                        'points' => $result->penaltyPoints[$id],
                        'total' => $match->totals()[$id] ?? 0,
                        'cards' => $this->sortedCards($state->player($id)->hand),
                    ],
                    array_map(strval(...), array_keys($result->penaltyPoints)),
                ),
            ],
            'tiebreak' => $match->tiebreakPlayers() ? array_map($game->seatName(...), $match->tiebreakPlayers()) : null,
            'isTiebreakRound' => $match->isTiebreakRound(),
            'matchOver' => $match->isOver(),
            'winners' => array_map($game->seatName(...), $match->winners()),
            'scoreLimit' => MatchMode::ScoreLimit === $match->settings->mode ? $match->settings->scoreLimit : null,
            'roundCount' => MatchMode::RoundCount === $match->settings->mode ? $match->settings->roundCount : null,
            'showTotals' => MatchMode::SingleRound !== $match->settings->mode,
            'roundNumber' => \count($match->results()) + ($round->isFinished() ? 0 : 1),
        ];
    }

    /**
     * The short notices at the table: "Miau" calls and departures of the other players.
     *
     * @return list<array{id: string, text: string}>
     */
    private function notices(Game $game, string $viewerId): array
    {
        $notices = [];
        foreach ($game->getLog() as $entry) {
            if (isset($entry['miau']) && $entry['miau']['player'] !== $viewerId) {
                $notices[] = ['id' => $entry['miau']['id'], 'text' => \sprintf('%s sagt „Miau“!', $game->seatName($entry['miau']['player']))];
            }
        }
        foreach ($game->getDepartures() as $departure) {
            if ($departure['player'] !== $viewerId) {
                $notices[] = ['id' => $departure['id'], 'text' => $this->departureText($game, $departure)];
            }
        }

        return $notices;
    }

    /**
     * @param array{player: string, to: 'lobby'|'next', id: string} $departure
     */
    private function departureText(Game $game, array $departure): string
    {
        return \sprintf('lobby' === $departure['to'] ? '%s hat den Tisch verlassen.' : '%s ist an den Tisch der neuen Partie gegangen.', $game->seatName($departure['player']));
    }

    /**
     * @param list<Card>       $hand
     * @param list<list<Card>> $legalPlays
     *
     * @return list<array<string, mixed>>
     */
    private function hand(array $hand, array $legalPlays): array
    {
        usort($hand, self::compare(...));

        $single = [];
        $double = [];
        foreach ($legalPlays as $cards) {
            if (1 === \count($cards)) {
                $single[$cards[0]->code()] = true;
            } else {
                $double[$cards[0]->code()] = true;
            }
        }

        $view = [];
        $seen = [];
        foreach ($hand as $card) {
            $code = $card->code();
            $first = !isset($seen[$code]);
            $seen[$code] = true;
            $view[] = $this->card($card) + [
                'playable' => isset($single[$code]),
                // The double button is shown on the first of the two identical cards only.
                'double' => $first && isset($double[$code]),
                'jack' => $card->is(Rank::Jack),
            ];
        }

        return $view;
    }

    /**
     * @return array<string, array<string, mixed>> avatar view per player ID
     */
    private function seatAvatars(Game $game): array
    {
        $userIds = array_filter(array_map(static fn (array $seat): ?string => $seat['userId'] ?? null, $game->getSeats()));
        $users = [];
        foreach ([] === $userIds ? [] : $this->users->findBy(['id' => array_values($userIds)]) as $user) {
            $users[$user->getId()->toRfc4122()] = $user;
        }

        $avatars = [];
        foreach ($game->getSeats() as $seat) {
            $user = $users[$seat['userId'] ?? ''] ?? null;
            $avatars[$seat['id']] = match (true) {
                $seat['bot'] => $this->avatars->forBot($seat['name']),
                null !== $user => $this->avatars->forUser($user),
                default => $this->avatars->forGuest(),
            };
        }

        return $avatars;
    }

    /**
     * @return array{startedAt: string, running: bool, duration: string, actions: int}|null
     */
    private function roundClock(Game $game): ?array
    {
        $startedAt = $game->getRoundStartedAt();
        if (null === $startedAt) {
            return null;
        }
        $endedAt = $game->getRoundEndedAt();

        return [
            'startedAt' => $startedAt->format('Uv'),
            'running' => null === $endedAt,
            // For a running round the browser counts on from this value.
            'duration' => $this->duration(($endedAt ?? $this->clock->now())->getTimestamp() - $startedAt->getTimestamp()),
            'actions' => $game->getRoundActions(),
        ];
    }

    /**
     * Formats seconds as "m:ss", or "h:mm:ss" from one hour on.
     */
    private function duration(int $seconds): string
    {
        $seconds = max(0, $seconds);
        $hours = intdiv($seconds, 3600);
        $minutes = intdiv($seconds % 3600, 60);

        return $hours > 0
            ? \sprintf('%d:%02d:%02d', $hours, $minutes, $seconds % 60)
            : \sprintf('%d:%02d', $minutes, $seconds % 60);
    }

    /**
     * @param list<Card> $cards
     *
     * @return list<array<string, mixed>>
     */
    private function sortedCards(array $cards): array
    {
        usort($cards, self::compare(...));

        return array_map($this->card(...), $cards);
    }

    private static function compare(Card $a, Card $b): int
    {
        return [$a->suit->value, $a->rank->strength()] <=> [$b->suit->value, $b->rank->strength()];
    }

    /**
     * @return array<string, mixed>
     */
    private function card(Card $card): array
    {
        return [
            'code' => $card->code(),
            'rank' => self::RANK_SHORT[$card->rank->value],
            'symbol' => self::SUIT_SYMBOLS[$card->suit->value],
            'red' => $this->isRed($card->suit),
            'label' => $card->label(),
        ];
    }

    private function isRed(Suit $suit): bool
    {
        return Suit::Hearts === $suit || Suit::Diamonds === $suit;
    }
}
