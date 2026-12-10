<?php

namespace App\Game\Round;

final readonly class RoundResult
{
    /**
     * @param array<string, int> $penaltyPoints per active player, the winner has 0
     */
    public function __construct(
        public string $winnerId,
        public int $multiplier,
        public array $penaltyPoints,
    ) {
    }
}
