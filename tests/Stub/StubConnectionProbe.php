<?php

namespace App\Tests\Stub;

use App\Entity\Game;
use App\Table\ConnectionProbe;

/**
 * Replaces the question to the Mercure hub in tests (config/services.yaml, when@test). By default every
 * human seat is connected.
 */
final class StubConnectionProbe implements ConnectionProbe
{
    /** @var list<string>|null */
    private static ?array $connected = null;

    /**
     * @param list<string>|null $seatIds null: every seat is connected
     */
    public static function connect(?array $seatIds): void
    {
        self::$connected = $seatIds;
    }

    public function connectedSeats(Game $game): ?array
    {
        return self::$connected ?? array_values(array_column(array_filter($game->getSeats(), static fn (array $seat): bool => !$seat['bot']), 'id'));
    }
}
