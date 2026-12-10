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

    /** @var list<string>|null players of the tiebreak round (MATCH-03) */
    private ?array $tiebreakPlayers = null;

    private ?string $tiebreakWinner = null;

    private ?Round $round = null;

    private bool $roundIsTiebreak = false;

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
     * @return list<string>
     */
    public function playerIds(): array
    {
        return $this->playerIds;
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

    /**
     * @return list<string>
     */
    public function eliminatedPlayers(): array
    {
        return $this->eliminated;
    }

    /**
     * MATCH-03: the players of the tiebreak round, or null when there is none.
     *
     * @return list<string>|null
     */
    public function tiebreakPlayers(): ?array
    {
        return null === $this->tiebreakPlayers ? null : array_values(array_intersect($this->tiebreakPlayers, $this->remainingPlayers()));
    }

    public function isTiebreakRound(): bool
    {
        return $this->roundIsTiebreak;
    }

    public function startNextRound(): Round
    {
        if (null !== $this->round && !$this->round->isFinished()) {
            throw new \LogicException('The current round is not finished.');
        }
        if (null !== $this->round && !$this->isCompleted($this->round)) {
            throw new \LogicException('Complete the finished round first.');
        }
        if ($this->isOver()) {
            throw new \LogicException('The match is over.');
        }

        $players = $this->tiebreakPlayers() ?? $this->remainingPlayers();
        // SETUP-05
        $startIndex = match ($this->settings->startPlayer) {
            StartPlayerMode::Rotate => \count($this->results) % \count($players),
            StartPlayerMode::Random => $this->randomizer->getInt(0, \count($players) - 1),
        };

        $this->roundIsTiebreak = null !== $this->tiebreakPlayers;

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
        $this->results[] = $result;

        if ($this->roundIsTiebreak) {
            // MATCH-03: the tiebreak decides the match, its points do not count.
            $this->tiebreakWinner = $result->winnerId;

            return $result;
        }

        foreach ($result->penaltyPoints as $playerId => $points) {
            $this->totals[$playerId] += $points;
        }

        if (MatchMode::SingleRound !== $this->settings->mode && $this->isOver()) {
            $leaders = $this->leaders();
            if (\count($leaders) > 1) {
                $this->tiebreakPlayers = $leaders;
            }
        }

        return $result;
    }

    /**
     * ONLINE-03 and MATCH-02: a player who loses the connection is out of the match and loses it.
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
        if (\count($this->remainingPlayers()) < 2 || null !== $this->tiebreakWinner) {
            return true;
        }
        if (null !== $this->tiebreakPlayers) {
            return \count($this->tiebreakPlayers()) < 2;
        }

        return match ($this->settings->mode) {
            MatchMode::SingleRound => [] !== $this->results,
            MatchMode::ScoreLimit => $this->limitReached(),
            MatchMode::RoundCount => \count($this->results) >= $this->settings->roundCount,
        };
    }

    /**
     * MATCH-01 and MATCH-03: the remaining player with the fewest penalty points, or the tiebreak winner.
     *
     * @return list<string>
     */
    public function winners(): array
    {
        if (!$this->isOver()) {
            return [];
        }
        if (null !== $this->tiebreakWinner) {
            return [$this->tiebreakWinner];
        }
        if (null !== $this->tiebreakPlayers) {
            return $this->tiebreakPlayers();
        }

        return $this->leaders();
    }

    private function isCompleted(Round $round): bool
    {
        return \in_array($round->result(), $this->results, true);
    }

    private function limitReached(): bool
    {
        return max($this->remainingTotals()) >= $this->settings->scoreLimit;
    }

    /**
     * @return list<string>
     */
    private function leaders(): array
    {
        $totals = $this->remainingTotals();
        $lowest = min($totals);

        // array_keys() turns numeric string keys into integers.
        return array_map(strval(...), array_keys(array_filter($totals, static fn (int $points): bool => $points === $lowest)));
    }

    /**
     * @return array<string, int>
     */
    private function remainingTotals(): array
    {
        return array_intersect_key($this->totals, array_flip($this->remainingPlayers()));
    }
}
