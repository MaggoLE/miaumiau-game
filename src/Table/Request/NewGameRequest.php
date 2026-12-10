<?php

namespace App\Table\Request;

use App\Game\GameMatch\MatchMode;
use App\Game\GameMatch\MatchSettings;
use App\Game\GameMatch\StartPlayerMode;
use Symfony\Component\Validator\Constraints as Assert;

final class NewGameRequest
{
    public const array TIME_LIMITS = [0, 10, 15, 20, 30, 45, 60];

    public function __construct(
        #[Assert\NotBlank]
        #[Assert\Length(max: 20)]
        public string $nickname = '',
        #[Assert\Range(min: 1, max: 5)]
        public int $bots = 3,
        #[Assert\Choice(callback: [MatchMode::class, 'values'])]
        public string $mode = 'single_round',
        #[Assert\Range(min: 50, max: 5000)]
        public int $scoreLimit = 500,
        #[Assert\Choice(callback: [StartPlayerMode::class, 'values'])]
        public string $startPlayer = 'rotate',
        /** Seconds per turn, 0 turns the time limit off */
        #[Assert\Choice(choices: self::TIME_LIMITS)]
        public int $timeLimit = 30,
    ) {
    }

    public function settings(): MatchSettings
    {
        return new MatchSettings(
            StartPlayerMode::from($this->startPlayer),
            MatchMode::from($this->mode),
            $this->scoreLimit,
            0 === $this->timeLimit ? null : $this->timeLimit,
        );
    }
}
