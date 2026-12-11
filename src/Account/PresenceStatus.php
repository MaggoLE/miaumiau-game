<?php

namespace App\Account;

/**
 * The online status of a registered player in the lobby. The order of the cases is the order of the list.
 */
enum PresenceStatus: string
{
    case Available = 'available';
    case Playing = 'playing';
    case Offline = 'offline';

    public function label(): string
    {
        return match ($this) {
            self::Available => 'verfügbar',
            self::Playing => 'im Spiel',
            self::Offline => 'offline',
        };
    }
}
