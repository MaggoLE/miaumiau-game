<?php

namespace App\Entity;

use App\Game\GameMatch\GameMatch;
use App\Repository\GameRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * A game table. The match with all rounds is stored as one serialized object.
 */
#[ORM\Entity(repositoryClass: GameRepository::class)]
class Game
{
    public const int LOG_SIZE = 40;

    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME, unique: true)]
    private Uuid $id;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column]
    private \DateTimeImmutable $updatedAt;

    /**
     * userId is the ID of the account of the seat. Guests and bots have none, and games from before
     * the accounts have no key at all.
     *
     * @var list<array{id: string, name: string, bot: bool, userId?: string|null, deleted?: bool}>
     */
    #[ORM\Column(type: Types::JSON)]
    private array $seats;

    /** @var Collection<int, GameParticipant> */
    #[ORM\OneToMany(targetEntity: GameParticipant::class, mappedBy: 'game', cascade: ['persist'])]
    private Collection $participants;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $finishedAt = null;

    #[ORM\Column(type: Types::TEXT, length: 16777215)]
    private string $matchData;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $turnDeadline = null;

    /**
     * When the bot on turn moves. The bot "thinks" for a few seconds, and every browser at the table
     * asks for the move at this time. Null in games from before: the bot moves at once.
     */
    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $botMoveAt = null;

    /**
     * The newest entries of the game log. Each entry has its number within the round and the seconds
     * since the round started. An entry of a valid "Miau" call has the key miau with the player ID and
     * an ID of the entry, so that browsers show the call once. Entries from before have no such key.
     *
     * @var list<array{number: int, text: string, seconds: int, miau?: array{player: string, id: string}}>
     */
    #[ORM\Column(type: Types::JSON)]
    private array $log = [];

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $roundStartedAt = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $roundEndedAt = null;

    /**
     * Players who left the table after the end of the match: to the lobby, or to the table of the
     * next match. The ID lets each browser show the notice once.
     *
     * @var list<array{player: string, to: 'lobby'|'next', id: string}>|null
     */
    #[ORM\Column(type: Types::JSON, nullable: true)]
    private ?array $departures = null;

    /**
     * Seats of humans without a connection, with the time when the connection was found missing
     * (ONLINE-03). Null when every seat is connected, and in games from before.
     *
     * @var array<string, string>|null player ID => ATOM time
     */
    #[ORM\Column(type: Types::JSON, nullable: true)]
    private ?array $absences = null;

    /** Number of log entries in the current round */
    #[ORM\Column(type: Types::INTEGER)]
    private int $roundActions = 0;

    // The type is required: Doctrine cannot detect it for optimistic locking.
    #[ORM\Version]
    #[ORM\Column(type: Types::INTEGER)]
    private int $version = 1;

    private ?GameMatch $match = null;

    /**
     * @param list<array{id: string, name: string, bot: bool, user?: User|null}> $seats
     */
    public function __construct(array $seats, GameMatch $match, \DateTimeImmutable $now)
    {
        $this->id = Uuid::v7();
        $this->participants = new ArrayCollection();
        $this->seats = [];
        foreach ($seats as $seat) {
            $user = $seat['user'] ?? null;
            $this->seats[] = ['id' => $seat['id'], 'name' => $seat['name'], 'bot' => $seat['bot'], 'userId' => $user?->getId()->toRfc4122()];
            $this->participants->add(new GameParticipant($this, $seat['id'], $seat['name'], $seat['bot'], $user));
        }
        $this->createdAt = $now;
        $this->updatedAt = $now;
        $this->storeMatch($match, $now);
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    /**
     * @return list<array{id: string, name: string, bot: bool, userId?: string|null, deleted?: bool}>
     */
    public function getSeats(): array
    {
        return $this->seats;
    }

    /**
     * @return Collection<int, GameParticipant>
     */
    public function getParticipants(): Collection
    {
        return $this->participants;
    }

    /**
     * The player ID of the seat that belongs to the user, or null.
     */
    public function seatOfUser(User $user): ?string
    {
        foreach ($this->seats as $seat) {
            if (($seat['userId'] ?? null) === $user->getId()->toRfc4122()) {
                return $seat['id'];
            }
        }

        return null;
    }

    public function isGuest(string $playerId): bool
    {
        foreach ($this->seats as $seat) {
            if ($seat['id'] === $playerId) {
                return !$seat['bot'] && null === ($seat['userId'] ?? null) && !($seat['deleted'] ?? false);
            }
        }

        return false;
    }

    /**
     * A guest who logs in takes the seat into the account, with the player name of the account.
     * Returns false when the seat is not a guest seat.
     */
    public function assignSeatToUser(string $playerId, User $user): bool
    {
        if (!$this->isGuest($playerId)) {
            return false;
        }
        foreach ($this->seats as $index => $seat) {
            if ($seat['id'] === $playerId) {
                $this->seats[$index]['userId'] = $user->getId()->toRfc4122();
                $this->seats[$index]['name'] = $user->getPlayerName();
            }
        }
        $this->participant($playerId)?->assignTo($user);

        return true;
    }

    /**
     * Shows the new player name of an account at its seat.
     */
    public function renameSeatOfUser(User $user): void
    {
        $playerId = $this->seatOfUser($user);
        if (null === $playerId) {
            return;
        }
        foreach ($this->seats as $index => $seat) {
            if ($seat['id'] === $playerId) {
                $this->seats[$index]['name'] = $user->getPlayerName();
            }
        }
        $this->participant($playerId)?->assignTo($user);
    }

    /**
     * The account is deleted: the seat keeps its cards and points, but no longer shows the player name.
     */
    public function removeUser(User $user): void
    {
        $playerId = $this->seatOfUser($user);
        if (null === $playerId) {
            return;
        }
        foreach ($this->seats as $index => $seat) {
            if ($seat['id'] === $playerId) {
                $this->removeNameFromLog($seat['name']);
                $this->seats[$index] = ['id' => $seat['id'], 'name' => User::DELETED_PLAYER_NAME, 'bot' => false, 'userId' => null, 'deleted' => true];
            }
        }
        $this->participant($playerId)?->removeUser();
    }

    /**
     * The log keeps names as plain text. The name is replaced as a whole word, so "Annabell" stays when
     * "Anna" goes. A name that is also a word of the log, such as "Dame", is replaced there too: the
     * privacy page promises that the name goes.
     */
    private function removeNameFromLog(string $name): void
    {
        $pattern = '/(?<![\\p{L}\\p{N}_])'.preg_quote($name, '/').'(?![\\p{L}\\p{N}_])/u';
        foreach ($this->log as $index => $entry) {
            $this->log[$index]['text'] = preg_replace($pattern, User::DELETED_PLAYER_NAME, $entry['text']) ?? $entry['text'];
        }
    }

    public function getFinishedAt(): ?\DateTimeImmutable
    {
        return $this->finishedAt;
    }

    /**
     * Records the result of the match for the statistics.
     *
     * @param array<string, int> $totals    penalty points per player ID
     * @param list<string>       $winnerIds
     */
    public function finish(array $totals, array $winnerIds, \DateTimeImmutable $now): void
    {
        $this->finishedAt = $now;
        foreach ($this->participants as $participant) {
            $participant->finish($totals[$participant->getSeatId()] ?? 0, \in_array($participant->getSeatId(), $winnerIds, true));
        }
    }

    private function participant(string $playerId): ?GameParticipant
    {
        foreach ($this->participants as $participant) {
            if ($participant->getSeatId() === $playerId) {
                return $participant;
            }
        }

        return null;
    }

    public function seatName(string $playerId): string
    {
        foreach ($this->seats as $seat) {
            if ($seat['id'] === $playerId) {
                return $seat['name'];
            }
        }

        return $playerId;
    }

    public function humanCount(): int
    {
        return \count(array_filter($this->seats, static fn (array $seat): bool => !$seat['bot']));
    }

    public function isBot(string $playerId): bool
    {
        foreach ($this->seats as $seat) {
            if ($seat['id'] === $playerId) {
                return $seat['bot'];
            }
        }

        return false;
    }

    public function getMatch(): GameMatch
    {
        if (null === $this->match) {
            $match = unserialize(base64_decode($this->matchData, true) ?: '');
            if (!$match instanceof GameMatch) {
                throw new \UnexpectedValueException(\sprintf('The match data of game %s is broken.', $this->id));
            }
            $this->match = $match;
        }

        return $this->match;
    }

    public function storeMatch(GameMatch $match, \DateTimeImmutable $now): void
    {
        $this->match = $match;
        $this->matchData = base64_encode(serialize($match));
        $this->updatedAt = $now;
    }

    public function getBotMoveAt(): ?\DateTimeImmutable
    {
        return $this->botMoveAt;
    }

    public function setBotMoveAt(?\DateTimeImmutable $botMoveAt): void
    {
        $this->botMoveAt = $botMoveAt;
    }

    public function getTurnDeadline(): ?\DateTimeImmutable
    {
        return $this->turnDeadline;
    }

    public function setTurnDeadline(?\DateTimeImmutable $turnDeadline): void
    {
        $this->turnDeadline = $turnDeadline;
    }

    /**
     * @return list<array{number: int|null, text: string, seconds: int|null, miau?: array{player: string, id: string}}>
     */
    public function getLog(): array
    {
        // Games from before the numbered log store plain strings.
        return array_map(
            static fn (array|string $entry): array => \is_string($entry) ? ['number' => null, 'text' => $entry, 'seconds' => null] : $entry,
            $this->log,
        );
    }

    public function startRound(\DateTimeImmutable $now): void
    {
        $this->roundStartedAt = $now;
        $this->roundEndedAt = null;
        $this->roundActions = 0;
    }

    public function endRound(\DateTimeImmutable $now): void
    {
        $this->roundEndedAt ??= $now;
    }

    /**
     * @param string|null $miauBy the player ID, when the entry is a valid "Miau" call
     */
    public function logAction(string $text, \DateTimeImmutable $now, ?string $miauBy = null): void
    {
        ++$this->roundActions;
        $entry = [
            'number' => $this->roundActions,
            'text' => $text,
            'seconds' => null === $this->roundStartedAt ? 0 : $now->getTimestamp() - $this->roundStartedAt->getTimestamp(),
        ];
        if (null !== $miauBy) {
            $entry['miau'] = ['player' => $miauBy, 'id' => bin2hex(random_bytes(4))];
        }
        $this->log[] = $entry;
        $this->log = \array_slice($this->log, -self::LOG_SIZE);
    }

    public function getRoundStartedAt(): ?\DateTimeImmutable
    {
        return $this->roundStartedAt;
    }

    public function getRoundEndedAt(): ?\DateTimeImmutable
    {
        return $this->roundEndedAt;
    }

    public function getRoundActions(): int
    {
        return $this->roundActions;
    }

    public function getVersion(): int
    {
        return $this->version;
    }

    /**
     * @return array<string, \DateTimeImmutable> player ID => since when the seat has no connection
     */
    public function getAbsences(): array
    {
        return array_map(static fn (string $since): \DateTimeImmutable => new \DateTimeImmutable($since), $this->absences ?? []);
    }

    /**
     * @param array<string, \DateTimeImmutable> $absences
     */
    public function setAbsences(array $absences): void
    {
        $this->absences = [] === $absences ? null : array_map(static fn (\DateTimeImmutable $since): string => $since->format(\DATE_ATOM), $absences);
    }

    /**
     * @param 'lobby'|'next' $to
     *
     * @return bool false when the player has left before
     */
    public function recordDeparture(string $playerId, string $to, \DateTimeImmutable $now): bool
    {
        foreach ($this->departures ?? [] as $departure) {
            if ($departure['player'] === $playerId) {
                return false;
            }
        }
        $this->departures[] = ['player' => $playerId, 'to' => $to, 'id' => bin2hex(random_bytes(4))];
        $this->updatedAt = $now;

        return true;
    }

    /**
     * @return list<array{player: string, to: 'lobby'|'next', id: string}>
     */
    public function getDepartures(): array
    {
        return $this->departures ?? [];
    }
}
