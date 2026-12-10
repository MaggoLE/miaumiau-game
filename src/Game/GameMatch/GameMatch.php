<?php

namespace App\Game\GameMatch;

use App\Game\Round\Round;
use App\Game\Round\RoundResult;
use App\Game\Rule\RuleBook;
use Random\Randomizer;

/**
 * A match of one or more rounds (MATCH-01). "Match" is a reserved word in PHP.
 */
final class GameMatch
{
    /** @var array<string, int> */
    private array $totals;

    /** @var list<string> */
    private array $eliminated = [];

    /** @var list<RoundResult> */
    private array $results = [];

    private ?Round $round = null;

    /**
     * @param list<string> $playerIds in seating order, clockwise
     */
    public function __construct(
        private readonly array $playerIds,
        public readonly MatchSettings $settings,
        private readonly RuleBook $rules,
        private readonly Randomizer $randomizer,
    ) {
        $this->totals = array_fill_keys($playerIds, 0);
    }

    public function currentRound(): ?Round
    {
        return $this->round;
    }

    /**
     * @return array<string, int>
     */
    public function totals(): array
    {
        return $this->totals;
    }

    /**
     * @return list<RoundResult>
     */
    public function results(): array
    {
        return $this->results;
    }

    /**
     * @return list<string>
     */
    public function remainingPlayers(): array
    {
        return array_values(array_diff($this->playerIds, $this->eliminated));
    }

    public function startNextRound(): Round
    {
        if (null !== $this->round && !$this->round->isFinished()) {
            throw new \LogicException('The current round is not finished.');
        }
        if ($this->isOver()) {
            throw new \LogicException('The match is over.');
        }

        $players = $this->remainingPlayers();
        // SETUP-05
        $startIndex = match ($this->settings->startPlayer) {
            StartPlayerMode::Rotate => \count($this->results) % \count($players),
            StartPlayerMode::Random => $this->randomizer->getInt(0, \count($players) - 1),
        };

        return $this->round = Round::deal($players, $startIndex, $this->rules, $this->randomizer);
    }

    /**
     * Adds the penalty points of the finished round to the totals.
     */
    public function completeRound(): RoundResult
    {
        $result = $this->round?->result() ?? throw new \LogicException('No finished round to complete.');
        if (\in_array($result, $this->results, true)) {
            return $result;
        }

        foreach ($result->penaltyPoints as $playerId => $points) {
            $this->totals[$playerId] += $points;
        }
        $this->results[] = $result;

        return $result;
    }

    /**
     * ONLINE-03 and OP-4: a player who loses the connection is out of the match and loses it.
     */
    public function eliminate(string $playerId): void
    {
        if (\in_array($playerId, $this->eliminated, true)) {
            return;
        }
        $this->eliminated[] = $playerId;
        $this->round?->leave($playerId);
    }

    public function isOver(): bool
    {
        if (\count($this->remainingPlayers()) < 2) {
            return true;
        }

        return match ($this->settings->mode) {
            MatchMode::SingleRound => [] !== $this->results,
            MatchMode::ScoreLimit => max(array_intersect_key($this->totals, array_flip($this->remainingPlayers()))) >= $this->settings->scoreLimit,
        };
    }

    /**
     * MATCH-01 and OP-5: the remaining players with the fewest penalty points. Ties make several winners.
     *
     * @return list<string>
     */
    public function winners(): array
    {
        if (!$this->isOver()) {
            return [];
        }

        $totals = array_intersect_key($this->totals, array_flip($this->remainingPlayers()));
        $lowest = min($totals);

        return array_keys(array_filter($totals, static fn (int $points): bool => $points === $lowest));
    }
}
