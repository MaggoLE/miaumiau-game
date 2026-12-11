<?php

namespace App\Table;

use App\Entity\Game;
use App\Entity\User;
use App\Game\Bot\SimpleBot;
use App\Game\Card\Suit;
use App\Game\GameMatch\GameMatch;
use App\Game\GameMatch\MatchSettings;
use App\Game\Round\Call;
use App\Game\Round\Play;
use App\Game\Round\Round;
use App\Game\Round\RoundEvent;
use App\Game\Rule\RuleBook;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Random\Engine\Xoshiro256StarStar;
use Random\Randomizer;

/**
 * Runs the moves of a game table and stores the result.
 */
final readonly class GameManager
{
    /**
     * A human move that arrives shortly after the deadline still counts, because of network delays.
     */
    private const int GRACE_SECONDS = 2;

    /**
     * A bot thinks for a random time in this range, so that the game does not feel mechanical. Whole
     * seconds, because the database stores the time without fractions.
     */
    public const int BOT_DELAY_MIN_SECONDS = 3;
    public const int BOT_DELAY_MAX_SECONDS = 5;

    /** A request for the bot move may arrive this early: the clocks of browser and server differ a little. */
    private const int BOT_EARLY_MS = 500;

    public function __construct(
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
        private EventDescriber $describer,
    ) {
    }

    /**
     * @param User|null    $user     the account of the human player, or null for a guest
     * @param list<string> $botNames one name per bot
     *
     * @return array{Game, string} the game and the player ID of the human player
     */
    public function createGameAgainstBots(string $nickname, ?User $user, array $botNames, MatchSettings $settings): array
    {
        $humanId = 'p-'.bin2hex(random_bytes(6));
        $seats = [['id' => $humanId, 'name' => $user?->getPlayerName() ?? $nickname, 'bot' => false, 'user' => $user]];
        foreach ($botNames as $index => $name) {
            $seats[] = ['id' => 'bot-'.($index + 1), 'name' => $name, 'bot' => true];
        }

        return [$this->createGame($seats, $settings), $humanId];
    }

    /**
     * A new match against the same bots, with the same settings. The seats keep their IDs, so the
     * human player keeps the seat.
     */
    public function playAgain(Game $game): Game
    {
        $seats = [];
        foreach ($game->getSeats() as $seat) {
            $userId = $seat['userId'] ?? null;
            $seats[] = [
                'id' => $seat['id'],
                'name' => $seat['name'],
                'bot' => $seat['bot'],
                'user' => null === $userId ? null : $this->entityManager->find(User::class, $userId),
            ];
        }

        return $this->createGame($seats, $game->getMatch()->settings);
    }

    /**
     * Starts a match with the given seats, in seating order.
     *
     * @param list<array{id: string, name: string, bot: bool, user?: User|null}> $seats
     */
    public function createGame(array $seats, MatchSettings $settings): Game
    {
        // The randomizer is stored with the match. Xoshiro256StarStar can be serialized, the default engine cannot.
        $randomizer = new Randomizer(new Xoshiro256StarStar(random_bytes(32)));
        $match = new GameMatch(array_column($seats, 'id'), $settings, RuleBook::standard(), $randomizer);
        $match->startNextRound();

        $game = new Game($seats, $match, $this->clock->now());
        $this->finishMove($game);
        $this->entityManager->persist($game);
        $this->entityManager->flush();

        return $game;
    }

    public function wishStartSuit(Game $game, string $playerId, Suit $suit): void
    {
        $this->humanMove($game, $playerId, static fn (Round $round) => $round->wishStartSuit($playerId, $suit));
    }

    public function play(Game $game, Play $play): void
    {
        $this->humanMove($game, (string) $play->playerId, static fn (Round $round) => $round->play($play));
    }

    public function draw(Game $game, string $playerId): void
    {
        $this->humanMove($game, $playerId, static fn (Round $round) => $round->draw($playerId));
    }

    /**
     * Moves the game on by one step: a timeout when the time of a human player is up (ONLINE-02),
     * otherwise one move of a bot. Returns false when there was nothing to do.
     */
    public function advance(Game $game): bool
    {
        $round = $this->runningRound($game);
        if (null === $round) {
            return false;
        }

        $playerId = $round->currentPlayerId();
        $botMoveAt = $game->getBotMoveAt();
        if ($game->isBot($playerId) && null !== $botMoveAt && $this->clock->now() < $botMoveAt->modify(\sprintf('-%d milliseconds', self::BOT_EARLY_MS))) {
            return false;
        }
        if ($game->isBot($playerId)) {
            $move = new SimpleBot(new Randomizer())->decide($round, $playerId);
            match (true) {
                null !== $move->startWish => $round->wishStartSuit($playerId, $move->startWish),
                null !== $move->play => $round->play($move->play),
                default => $round->draw($playerId),
            };
        } elseif (!$this->isExpired($game, 0)) {
            return false;
        } else {
            $round->timeout($playerId);
        }

        $this->finishMove($game);
        $this->entityManager->flush();

        return true;
    }

    /**
     * ONLINE-03: a human without a connection keeps the seat for the grace period, then the player is out.
     * Only at tables with several humans, while a round runs.
     *
     * @param list<string> $connected the seats with a connection
     *
     * @return bool whether something changed that the players should see
     */
    public function checkConnections(Game $game, array $connected): bool
    {
        $match = $game->getMatch();
        // Between two rounds the round result is complete, and nobody waits for the absent player.
        if (null === $this->runningRound($game) || !MatchSettings::eliminatesOnLostConnection($game->humanCount())) {
            return false;
        }

        $now = $this->clock->now();
        $before = $game->getAbsences();
        $absences = [];
        $leaving = [];
        foreach ($game->getSeats() as $seat) {
            $id = $seat['id'];
            if ($seat['bot'] || \in_array($id, $connected, true) || \in_array($id, $match->eliminatedPlayers(), true)) {
                continue;
            }
            $since = $before[$id] ?? $now;
            if ($now >= $since->modify(\sprintf('+%d seconds', MatchSettings::RECONNECT_GRACE_PERIOD))) {
                $leaving[] = $id;
            } else {
                $absences[$id] = $since;
            }
        }

        foreach ($leaving as $id) {
            $game->logAction(\sprintf('%s ist seit %d Sekunden nicht verbunden und scheidet aus.', $game->seatName($id), MatchSettings::RECONNECT_GRACE_PERIOD), $now);
            $match->eliminate($id);
        }
        $game->setAbsences($absences);
        if ([] !== $leaving) {
            $this->finishMove($game);
        }
        $changed = [] !== $leaving || array_keys($absences) !== array_keys($before);
        if ($changed) {
            $this->entityManager->flush();
        }

        return $changed;
    }

    public function startNextRound(Game $game): void
    {
        $match = $game->getMatch();
        if ($match->isOver() || !($match->currentRound()?->isFinished() ?? true)) {
            return;
        }

        $match->startNextRound();
        $this->finishMove($game);
        $this->entityManager->flush();
    }

    /**
     * @param \Closure(Round): void $move
     *
     * @throws TimeIsUp
     */
    private function humanMove(Game $game, string $playerId, \Closure $move): void
    {
        $round = $this->runningRound($game) ?? throw new \App\Game\Round\IllegalMove('END-01', 'The round is over.');

        if ($round->currentPlayerId() === $playerId && $this->isExpired($game, self::GRACE_SECONDS)) {
            $round->timeout($playerId);
            $this->finishMove($game);
            $this->entityManager->flush();

            throw new TimeIsUp();
        }

        $move($round);
        $this->finishMove($game);
        $this->entityManager->flush();
    }

    /**
     * The player ID of a "Miau" call that is right (CALL-01): the player has one card left after the move.
     * A false call (CALL-03) is not announced.
     */
    private function validMiau(RoundEvent $event, Round $round): ?string
    {
        if (RoundEvent::CALLED !== $event->type || Call::Mau->value !== ($event->data['call'] ?? null) || null === $event->playerId) {
            return null;
        }

        return 1 === $round->state()->player($event->playerId)->handSize() ? $event->playerId : null;
    }

    private function runningRound(Game $game): ?Round
    {
        $round = $game->getMatch()->currentRound();

        return null === $round || $round->isFinished() ? null : $round;
    }

    private function isExpired(Game $game, int $graceSeconds): bool
    {
        $deadline = $game->getTurnDeadline();

        return null !== $deadline && $this->clock->now() >= $deadline->modify(\sprintf('+%d seconds', $graceSeconds));
    }

    /**
     * Writes the log, completes a finished round and sets the deadline of the next human turn.
     */
    private function finishMove(Game $game): void
    {
        $match = $game->getMatch();
        $round = $match->currentRound();
        \assert(null !== $round);

        $now = $this->clock->now();
        foreach ($round->releaseEvents() as $event) {
            if (RoundEvent::START_CARD === $event->type) {
                $game->startRound($now);
            }
            $line = $this->describer->describe($event, $game);
            if (null !== $line) {
                $game->logAction($line, $now, $this->validMiau($event, $round));
            }
        }

        if ($round->isFinished()) {
            $match->completeRound();
            $game->endRound($now);
        }
        if ($match->isOver() && null === $game->getFinishedAt()) {
            $game->finish($match->totals(), $match->winners(), $now);
        }

        $limit = $match->settings->turnTimeLimit;
        $humanOnTurn = !$round->isFinished() && !$game->isBot($round->currentPlayerId());
        $game->setTurnDeadline($humanOnTurn && null !== $limit ? $now->modify(\sprintf('+%d seconds', $limit)) : null);
        $botOnTurn = !$round->isFinished() && $game->isBot($round->currentPlayerId());
        $game->setBotMoveAt($botOnTurn ? $now->modify(\sprintf('+%d seconds', random_int(self::BOT_DELAY_MIN_SECONDS, self::BOT_DELAY_MAX_SECONDS))) : null);
        $game->storeMatch($match, $now);
    }
}
