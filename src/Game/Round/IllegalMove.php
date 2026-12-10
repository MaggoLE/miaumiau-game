<?php

namespace App\Game\Round;

final class IllegalMove extends \DomainException
{
    public function __construct(
        public readonly string $ruleId,
        string $message,
    ) {
        parent::__construct(\sprintf('%s: %s', $ruleId, $message));
    }
}
