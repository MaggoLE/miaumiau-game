<?php

namespace App\Game\GameMatch;

/**
 * cfg.start_player (SETUP-05).
 */
enum StartPlayerMode: string
{
    case Rotate = 'rotate';
    case Random = 'random';
}
