<?php

namespace App\Table\Request;

use App\Game\GameMatch\MatchMode;
use App\Game\GameMatch\MatchSettings;
use App\Game\GameMatch\StartPlayerMode;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * The form to open a table for several humans. The time limit is required and at most 30 seconds (ONLINE-01).
 */
final class NewTableRequest
{
    public const array TIME_LIMITS = [10, 15, 20, 30];

    public function __construct(
        /** Only guests send a nickname. A logged-in player plays with the player name of the account. */
        #[Assert\Length(max: 20)]
        public string $nickname = '',
        /** Listed in the lobby, or only reachable with the invite link */
        public bool $public = false,
        #[Assert\Choice(callback: [MatchMode::class, 'values'])]
        public string $mode = 'single_round',
        #[Assert\Range(min: 50, max: 5000)]
        public int $scoreLimit = 500,
        #[Assert\Range(min: 1, max: MatchSettings::MAX_ROUND_COUNT)]
        public int $roundCount = 5,
        #[Assert\Choice(callback: [StartPlayerMode::class, 'values'])]
        public string $startPlayer = 'rotate',
        #[Assert\Choice(choices: self::TIME_LIMITS)]
        public int $timeLimit = MatchSettings::MAX_MULTIPLAYER_TURN_TIME_LIMIT,
    ) {
    }

    /**
     * @return array{startPlayer: string, mode: string, scoreLimit: int, turnTimeLimit: int, roundCount: int}
     */
    public function settings(): array
    {
        return [
            'startPlayer' => $this->startPlayer,
            'mode' => $this->mode,
            'scoreLimit' => $this->scoreLimit,
            'turnTimeLimit' => $this->timeLimit,
            'roundCount' => $this->roundCount,
        ];
    }
}
