<?php

namespace App\Admin;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * Query string of the user list.
 */
final class UserSearch
{
    public const int PER_PAGE = 50;

    public function __construct(
        #[Assert\Length(max: 180)]
        public string $q = '',
        #[Assert\Positive]
        public int $page = 1,
    ) {
    }
}
