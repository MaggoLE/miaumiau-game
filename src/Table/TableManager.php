<?php

namespace App\Table;

use App\Entity\Game;
use App\Entity\GameTable;
use App\Entity\User;
use App\Repository\UserRepository;
use App\Table\Request\NewGameRequest;
use App\Table\Request\NewTableRequest;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

/**
 * Opens tables for several humans, seats the players and starts the game.
 * A refused action throws a TableRefused with a message for the player.
 */
final readonly class TableManager
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
        private GameManager $games,
        private UserRepository $users,
        private LiveUpdates $live,
    ) {
    }

    /**
     * @return array{GameTable, string} the table and the seat ID of the host
     */
    public function open(NewTableRequest $data, ?User $user): array
    {
        $name = $this->playerName($data->nickname, $user);
        $table = new GameTable($data->public, $data->settings(), $this->clock->now());
        $seatId = $table->addSeat($name, false, $user, $this->clock->now());
        $this->entityManager->persist($table);
        $this->save($table);

        return [$table, $seatId];
    }

    /**
     * @return string the seat ID of the new player
     */
    public function join(GameTable $table, string $nickname, ?User $user): string
    {
        $this->assertWaiting($table);
        if ($table->isFull()) {
            throw new TableRefused('Der Tisch ist schon voll.');
        }
        $name = $this->playerName($nickname, $user);
        if ($table->isNameTaken($name)) {
            throw new TableRefused(\sprintf('Am Tisch sitzt schon jemand mit dem Namen „%s“. Wähle bitte einen anderen Namen.', $name));
        }

        $seatId = $table->addSeat($name, false, $user, $this->clock->now());
        $this->save($table);

        return $seatId;
    }

    public function addBot(GameTable $table, string $hostSeatId): void
    {
        $this->assertHost($table, $hostSeatId);
        if ($table->isFull()) {
            throw new TableRefused('Der Tisch ist schon voll.');
        }

        $names = array_filter(NewGameRequest::DEFAULT_BOT_NAMES, static fn (string $name): bool => !$table->isNameTaken($name));
        $table->addSeat(reset($names) ?: 'Bot', true, null, $this->clock->now());
        $this->save($table);
    }

    /**
     * The host removes a bot or a player.
     */
    public function removeSeat(GameTable $table, string $hostSeatId, string $seatId): void
    {
        $this->assertHost($table, $hostSeatId);
        if ($seatId === $hostSeatId || !$table->hasSeat($seatId)) {
            throw new TableRefused('Diesen Platz kannst du nicht freigeben.');
        }

        $table->removeSeat($seatId, $this->clock->now());
        $this->save($table);
    }

    /**
     * A player leaves the table. When the host leaves, the table closes.
     */
    public function leave(GameTable $table, string $seatId): void
    {
        $this->assertWaiting($table);
        if (!$table->hasSeat($seatId)) {
            return;
        }

        $table->removeSeat($seatId, $this->clock->now());
        $this->save($table);
    }

    public function start(GameTable $table, string $hostSeatId): Game
    {
        $this->assertHost($table, $hostSeatId);
        if (\count($table->getSeats()) < GameTable::MIN_SEATS) {
            throw new TableRefused('Zum Starten braucht der Tisch mindestens zwei Plätze. Lade jemanden ein oder setze einen Bot dazu.');
        }
        $settings = $table->matchSettings();
        // ONLINE-01: the form allows only these limits. The check stays here for tables of an older form.
        if (!$settings->allowsHumans($table->humanCount())) {
            throw new TableRefused('Mit mehreren Menschen am Tisch braucht jeder Zug ein Zeitlimit von höchstens 30 Sekunden.');
        }

        $seats = [];
        foreach ($table->getSeats() as $seat) {
            $user = null === $seat['userId'] ? null : $this->users->find($seat['userId']);
            $seats[] = ['id' => $seat['id'], 'name' => $seat['name'], 'bot' => $seat['bot'], 'user' => $user];
        }
        $game = $this->games->createGame($seats, $settings);
        $table->start($game, $this->clock->now());
        $this->save($table);

        return $game;
    }

    /**
     * At the end of a match a player opens the table of the next match, with the same settings and bots,
     * or joins it when another player was faster.
     *
     * @return array{GameTable, string} the new table and the seat ID of the player
     */
    public function playAgain(GameTable $table, string $name, ?User $user): array
    {
        $game = $table->getGame();
        if (null === $game || !$game->getMatch()->isOver()) {
            throw new TableRefused('Die Partie läuft noch.');
        }

        $next = $table->getNext();
        if (null !== $next) {
            $seatId = (null === $user ? null : $next->seatOfUser($user)) ?? $this->join($next, $name, $user);

            return [$next, $seatId];
        }

        $now = $this->clock->now();
        $next = new GameTable($table->isPublic(), $table->getSettings(), $now);
        $seatId = $next->addSeat(null === $user ? $name : $user->getPlayerName(), false, $user, $now);
        foreach ($table->getSeats() as $seat) {
            if ($seat['bot']) {
                $next->addSeat($seat['name'], true, null, $now);
            }
        }
        $this->entityManager->persist($next);
        $table->setNext($next);
        $this->save($next);
        $this->live->gameChanged($game);

        return [$next, $seatId];
    }

    private function playerName(string $nickname, ?User $user): string
    {
        if (null !== $user) {
            return $user->getPlayerName();
        }
        $nickname = trim($nickname);
        if ('' === $nickname) {
            throw new TableRefused('Bitte gib einen Nickname ein.');
        }
        if ($this->users->isPlayerNameTaken($nickname)) {
            throw new TableRefused(\sprintf('Den Namen „%s“ trägt schon ein Konto. Wähle einen anderen Namen, oder melde dich an.', $nickname));
        }

        return $nickname;
    }

    private function assertWaiting(GameTable $table): void
    {
        if ($table->isStarted()) {
            throw new TableRefused('Das Spiel an diesem Tisch hat schon begonnen.');
        }
        if ($table->isClosed()) {
            throw new TableRefused('Dieser Tisch ist geschlossen.');
        }
    }

    private function assertHost(GameTable $table, string $seatId): void
    {
        $this->assertWaiting($table);
        if ($seatId !== $table->hostSeatId()) {
            throw new TableRefused('Das darf nur, wer den Tisch eröffnet hat.');
        }
    }

    private function save(GameTable $table): void
    {
        $this->entityManager->flush();
        $this->live->tableChanged($table);
    }
}
