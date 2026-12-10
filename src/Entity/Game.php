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
     * @var list<string>
     */
    #[ORM\Column(type: Types::JSON)]
    private array $log = [];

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
     * @return list<string>
     */
    public function getLog(): array
    {
        return $this->log;
    }

    /**
     * @param list<string> $lines
     */
    public function appendLog(array $lines): void
    {
        $this->log = \array_slice([...$this->log, ...$lines], -self::LOG_SIZE);
    }

    public function getVersion(): int
    {
        return $this->version;
    }
}
