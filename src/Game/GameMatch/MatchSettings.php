<?php

namespace App\Game\GameMatch;

/**
 * The cfg.* values of Game-Rules.md, chosen when a match is created.
 */
final readonly class MatchSettings
{
    public const int MAX_TURN_TIME_LIMIT = 60;
    public const int MAX_ROUND_COUNT = 50;

    public function __construct(
        public StartPlayerMode $startPlayer = StartPlayerMode::Rotate,
        public MatchMode $mode = MatchMode::SingleRound,
        public int $scoreLimit = 500,
        /** Seconds per turn, or null when turns have no time limit (ONLINE-01) */
        public ?int $turnTimeLimit = null,
        public int $roundCount = 5,
    ) {
        if ($scoreLimit < 1) {
            throw new \InvalidArgumentException('cfg.score_limit must be at least 1.');
        }
        if ($roundCount < 1 || $roundCount > self::MAX_ROUND_COUNT) {
            throw new \InvalidArgumentException(\sprintf('cfg.round_count must be between 1 and %d.', self::MAX_ROUND_COUNT));
        }
        if (null !== $turnTimeLimit && ($turnTimeLimit < 1 || $turnTimeLimit > self::MAX_TURN_TIME_LIMIT)) {
            throw new \InvalidArgumentException(\sprintf('cfg.turn_time_limit must be between 1 and %d seconds.', self::MAX_TURN_TIME_LIMIT));
        }
    }
}
