<?php

namespace App\Table;

use App\Entity\Game;

/**
 * Mercure topics of a table. Every update is private: the hub sends it only to a browser whose
 * authorization cookie names the topic. A seat topic carries the hand of one player, so only
 * the viewer on that seat gets it in the cookie.
 */
final class TableTopics
{
    public static function table(Game $game): string
    {
        return 'urn:miaumiau:game:'.$game->getId();
    }

    public static function seat(Game $game, string $playerId): string
    {
        return self::table($game).':seat:'.$playerId;
    }

    /**
     * @return list<string>
     */
    public static function forViewer(Game $game, string $playerId): array
    {
        return [self::table($game), self::seat($game, $playerId)];
    }
}
