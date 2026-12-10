<?php

namespace App\Entity;

use App\Game\GameMatch\GameMatch;
use App\Repository\GameRepository;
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
     * @var list<array{id: string, name: string, bot: bool}>
     */
    #[ORM\Column(type: Types::JSON)]
    private array $seats;

    #[ORM\Column(type: Types::TEXT, length: 16777215)]
    private string $matchData;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $turnDeadline = null;

    /**
     * The newest entries of the game log. Each entry has its number within the round and the seconds
     * since the round started.
     *
     * @var list<array{number: int, text: string, seconds: int}>
     */
    #[ORM\Column(type: Types::JSON)]
    private array $log = [];

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $roundStartedAt = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $roundEndedAt = null;

    /** Number of log entries in the current round */
    #[ORM\Column(type: Types::INTEGER)]
    private int $roundActions = 0;

    // The type is required: Doctrine cannot detect it for optimistic locking.
    #[ORM\Version]
    #[ORM\Column(type: Types::INTEGER)]
    private int $version = 1;

    private ?GameMatch $match = null;

    /**
     * @param list<array{id: string, name: string, bot: bool}> $seats
     */
    public function __construct(array $seats, GameMatch $match, \DateTimeImmutable $now)
    {
        $this->id = Uuid::v7();
        $this->seats = $seats;
        $this->createdAt = $now;
        $this->updatedAt = $now;
        $this->storeMatch($match, $now);
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    /**
     * @return list<array{id: string, name: string, bot: bool}>
     */
    public function getSeats(): array
    {
        return $this->seats;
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

    public function getTurnDeadline(): ?\DateTimeImmutable
    {
        return $this->turnDeadline;
    }

    public function setTurnDeadline(?\DateTimeImmutable $turnDeadline): void
    {
        $this->turnDeadline = $turnDeadline;
    }

    /**
     * @return list<array{number: int|null, text: string, seconds: int|null}>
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

    public function logAction(string $text, \DateTimeImmutable $now): void
    {
        ++$this->roundActions;
        $this->log[] = [
            'number' => $this->roundActions,
            'text' => $text,
            'seconds' => null === $this->roundStartedAt ? 0 : $now->getTimestamp() - $this->roundStartedAt->getTimestamp(),
        ];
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
}
