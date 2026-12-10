<?php

namespace App\Game\GameMatch;

/**
 * cfg.match_mode (MATCH-01).
 */
enum MatchMode: string
{
    case SingleRound = 'single_round';
    case ScoreLimit = 'score_limit';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
