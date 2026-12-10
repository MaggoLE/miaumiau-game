<?php

namespace App\Game\Round;

enum Direction: int
{
    case Clockwise = 1;
    case CounterClockwise = -1;

    public function reversed(): self
    {
        return self::Clockwise === $this ? self::CounterClockwise : self::Clockwise;
    }
}
