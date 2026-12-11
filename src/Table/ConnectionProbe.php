<?php

namespace App\Table;

use App\Entity\Game;

/**
 * Tells which human seats of a game have a page open that is connected to the hub (ONLINE-03).
 */
interface ConnectionProbe
{
    /**
     * @return list<string>|null the IDs of the connected seats, or null when the hub cannot tell
     */
    public function connectedSeats(Game $game): ?array;
}
