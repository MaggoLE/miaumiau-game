<?php

namespace App\Entity;

use App\Repository\GameParticipantRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * One seat of a game, in a form that can be searched: for the list of a user's games and the statistics.
 * The match itself stays in the serialized data of the game.
 */
#[ORM\Entity(repositoryClass: GameParticipantRepository::class)]
#[ORM\UniqueConstraint(fields: ['game', 'seatId'])]
class GameParticipant
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    private ?User $user = null;

    /** Penalty points at the end of the match, null while the match is running */
    #[ORM\Column(nullable: true)]
    private ?int $penaltyPoints = null;

    /** Null while the match is running */
    #[ORM\Column(nullable: true)]
    private ?bool $won = null;

    public function __construct(
        #[ORM\ManyToOne(inversedBy: 'participants')]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private Game $game,
        #[ORM\Column(length: 20)]
        private string $seatId,
        #[ORM\Column(length: 20)]
        private string $name,
        #[ORM\Column]
        private bool $bot,
        ?User $user = null,
    ) {
        $this->user = $user;
    }

    public function isOf(User $user): bool
    {
        return $this->user?->getId()->equals($user->getId()) ?? false;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getGame(): Game
    {
        return $this->game;
    }

    public function getSeatId(): string
    {
        return $this->seatId;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function isBot(): bool
    {
        return $this->bot;
    }

    public function getUser(): ?User
    {
        return $this->user;
    }

    public function assignTo(User $user): void
    {
        $this->user = $user;
        $this->name = $user->getPlayerName();
    }

    public function removeUser(): void
    {
        $this->user = null;
        $this->name = User::DELETED_PLAYER_NAME;
    }

    public function getPenaltyPoints(): ?int
    {
        return $this->penaltyPoints;
    }

    public function isWon(): ?bool
    {
        return $this->won;
    }

    public function finish(int $penaltyPoints, bool $won): void
    {
        $this->penaltyPoints = $penaltyPoints;
        $this->won = $won;
    }
}
