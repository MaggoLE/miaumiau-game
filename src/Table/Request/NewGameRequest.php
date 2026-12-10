<?php

namespace App\Table\Request;

use App\Game\GameMatch\MatchMode;
use App\Game\GameMatch\MatchSettings;
use App\Game\GameMatch\StartPlayerMode;
use Symfony\Component\Validator\Constraints as Assert;

final class NewGameRequest
{
    public const array TIME_LIMITS = [0, 10, 15, 20, 30, 45, 60];
    public const array DEFAULT_BOT_NAMES = ['Minka', 'Felix', 'Mauzi', 'Tiger', 'Luna'];

    public function __construct(
        /** Only guests send a nickname. A logged-in player plays with the player name of the account. */
        #[Assert\Length(max: 20)]
        public string $nickname = '',
        #[Assert\Range(min: 1, max: 5)]
        public int $bots = 2,
        /** @var list<string> names for the bots, an empty name gets a default name */
        #[Assert\Count(max: 5)]
        #[Assert\All([new Assert\Type('string'), new Assert\Length(max: 20)])]
        public array $botNames = [],
        #[Assert\Choice(callback: [MatchMode::class, 'values'])]
        public string $mode = 'single_round',
        #[Assert\Range(min: 50, max: 5000)]
        public int $scoreLimit = 500,
        #[Assert\Range(min: 1, max: MatchSettings::MAX_ROUND_COUNT)]
        public int $roundCount = 5,
        #[Assert\Choice(callback: [StartPlayerMode::class, 'values'])]
        public string $startPlayer = 'rotate',
        /** Seconds per turn, 0 turns the time limit off */
        #[Assert\Choice(choices: self::TIME_LIMITS)]
        public int $timeLimit = 0,
    ) {
    }

    /**
     * @return list<string>
     */
    public function botNames(): array
    {
        $names = [];
        for ($i = 0; $i < $this->bots; ++$i) {
            $name = trim((string) ($this->botNames[$i] ?? ''));
            $names[] = '' === $name ? self::DEFAULT_BOT_NAMES[$i] : $name;
        }

        return $names;
    }

    public function settings(): MatchSettings
    {
        return new MatchSettings(
            StartPlayerMode::from($this->startPlayer),
            MatchMode::from($this->mode),
            $this->scoreLimit,
            0 === $this->timeLimit ? null : $this->timeLimit,
            $this->roundCount,
        );
    }
}
