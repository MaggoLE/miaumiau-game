<?php

namespace App\Game\Round;

/**
 * Something that happened in a round, for the user interface and the game log.
 */
final readonly class RoundEvent
{
    public const string START_CARD = 'start_card';
    public const string CARDS_PLAYED = 'cards_played';
    public const string CARDS_DRAWN = 'cards_drawn';
    public const string DIRECTION_CHANGED = 'direction_changed';
    public const string PLAYER_SKIPPED = 'player_skipped';
    public const string COLOR_WISHED = 'color_wished';
    public const string CALLED = 'called';
    public const string PLAYER_LEFT = 'player_left';
    public const string ROUND_ENDED = 'round_ended';

    /**
     * @param array<string, mixed> $data
     * @param string|null          $ruleId the rule that caused the event, for example "CHAIN-04"
     */
    public function __construct(
        public string $type,
        public ?string $playerId = null,
        public array $data = [],
        public ?string $ruleId = null,
    ) {
    }
}
