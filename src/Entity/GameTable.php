<?php

namespace App\Entity;

use App\Game\GameMatch\MatchMode;
use App\Game\GameMatch\MatchSettings;
use App\Game\GameMatch\StartPlayerMode;
use App\Repository\GameTableRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * A table for several humans before the game starts: the host opens it, players join with the invite
 * link or from the list of open tables, and the host fills free seats with bots and starts the game.
 */
#[ORM\Entity(repositoryClass: GameTableRepository::class)]
#[ORM\Index(fields: ['status', 'public', 'updatedAt'])]
class GameTable
{
    public const int MAX_SEATS = 6;
    public const int MIN_SEATS = 2;

    public const string WAITING = 'waiting';
    public const string STARTED = 'started';
    public const string CLOSED = 'closed';

    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME, unique: true)]
    private Uuid $id;

    /** The address of the table. Whoever knows it can join. */
    #[ORM\Column(length: 22, unique: true)]
    private string $token;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column]
    private \DateTimeImmutable $updatedAt;

    #[ORM\Column(length: 10)]
    private string $status = self::WAITING;

    /**
     * In seating order. The first seat is the host.
     *
     * @var list<array{id: string, name: string, bot: bool, userId: string|null}>
     */
    #[ORM\Column(type: Types::JSON)]
    private array $seats = [];

    /**
     * The cfg.* values of the match.
     *
     * @var array{startPlayer: string, mode: string, scoreLimit: int, turnTimeLimit: int, roundCount: int}
     */
    #[ORM\Column(type: Types::JSON)]
    private array $settings;

    #[ORM\OneToOne]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    private ?Game $game = null;

    /** The table of the next match, opened by a player at the end of this one */
    #[ORM\OneToOne]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    private ?GameTable $next = null;

    #[ORM\Version]
    #[ORM\Column(type: Types::INTEGER)]
    private int $version = 1;

    /**
     * @param array{startPlayer: string, mode: string, scoreLimit: int, turnTimeLimit: int, roundCount: int} $settings
     */
    public function __construct(
        #[ORM\Column]
        private bool $public,
        array $settings,
        \DateTimeImmutable $now,
    ) {
        $this->id = Uuid::v7();
        $this->token = rtrim(strtr(base64_encode(random_bytes(16)), '+/', '-_'), '=');
        $this->settings = $settings;
        $this->createdAt = $now;
        $this->updatedAt = $now;
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getToken(): string
    {
        return $this->token;
    }

    public function isPublic(): bool
    {
        return $this->public;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function isWaiting(): bool
    {
        return self::WAITING === $this->status;
    }

    public function isStarted(): bool
    {
        return self::STARTED === $this->status;
    }

    public function isClosed(): bool
    {
        return self::CLOSED === $this->status;
    }

    public function getGame(): ?Game
    {
        return $this->game;
    }

    /**
     * @return list<array{id: string, name: string, bot: bool, userId: string|null}>
     */
    public function getSeats(): array
    {
        return $this->seats;
    }

    public function hostSeatId(): ?string
    {
        return $this->seats[0]['id'] ?? null;
    }

    public function isFull(): bool
    {
        return \count($this->seats) >= self::MAX_SEATS;
    }

    public function humanCount(): int
    {
        return \count(array_filter($this->seats, static fn (array $seat): bool => !$seat['bot']));
    }

    public function hasSeat(string $seatId): bool
    {
        return \in_array($seatId, array_column($this->seats, 'id'), true);
    }

    public function seatOfUser(User $user): ?string
    {
        foreach ($this->seats as $seat) {
            if ($seat['userId'] === $user->getId()->toRfc4122()) {
                return $seat['id'];
            }
        }

        return null;
    }

    public function isNameTaken(string $name): bool
    {
        foreach ($this->seats as $seat) {
            if (mb_strtolower($seat['name']) === mb_strtolower($name)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Adds a human or a bot and returns the ID of the new seat.
     */
    public function addSeat(string $name, bool $bot, ?User $user, \DateTimeImmutable $now): string
    {
        $this->assertWaiting();
        if ($this->isFull()) {
            throw new \LogicException('The table is full.');
        }

        $id = $bot ? 'bot-'.bin2hex(random_bytes(3)) : 'p-'.bin2hex(random_bytes(6));
        $this->seats[] = ['id' => $id, 'name' => $name, 'bot' => $bot, 'userId' => $user?->getId()->toRfc4122()];
        $this->updatedAt = $now;

        return $id;
    }

    /**
     * Removes a seat. When the host leaves, the table closes.
     */
    public function removeSeat(string $seatId, \DateTimeImmutable $now): void
    {
        $this->assertWaiting();
        if ($seatId === $this->hostSeatId()) {
            $this->status = self::CLOSED;
        }
        $this->seats = array_values(array_filter($this->seats, static fn (array $seat): bool => $seat['id'] !== $seatId));
        $this->updatedAt = $now;
    }

    /**
     * @return array{startPlayer: string, mode: string, scoreLimit: int, turnTimeLimit: int, roundCount: int}
     */
    public function getSettings(): array
    {
        return $this->settings;
    }

    public function matchSettings(): MatchSettings
    {
        return new MatchSettings(
            StartPlayerMode::from($this->settings['startPlayer']),
            MatchMode::from($this->settings['mode']),
            $this->settings['scoreLimit'],
            $this->settings['turnTimeLimit'],
            $this->settings['roundCount'],
        );
    }

    public function start(Game $game, \DateTimeImmutable $now): void
    {
        $this->assertWaiting();
        $this->game = $game;
        $this->status = self::STARTED;
        $this->updatedAt = $now;
    }

    public function getNext(): ?self
    {
        return $this->next;
    }

    public function setNext(self $next): void
    {
        $this->next = $next;
    }

    private function assertWaiting(): void
    {
        if (!$this->isWaiting()) {
            throw new \LogicException('The table does not wait for players any more.');
        }
    }
}
