<?php

namespace App\Security;

use App\Account\Presence;
use App\Entity\User;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Security\Http\Event\LogoutEvent;

/**
 * A player who logs out is offline at once. The page stays open, so the browser sends no last sign of life.
 */
#[AsEventListener]
final readonly class PresenceOnLogout
{
    public function __construct(
        private Presence $presence,
    ) {
    }

    public function __invoke(LogoutEvent $event): void
    {
        $user = $event->getToken()?->getUser();
        if ($user instanceof User) {
            $this->presence->gone($user);
        }
    }
}
