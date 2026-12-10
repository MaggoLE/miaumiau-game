<?php

namespace App\Game\Round;

/**
 * The announcement a player makes together with a play (CALL-01, CALL-02).
 */
enum Call: string
{
    case None = 'none';
    case Mau = 'mau';
    case MauMau = 'maumau';
}
