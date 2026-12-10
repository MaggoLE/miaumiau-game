<?php

namespace App\Security;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAccountStatusException;
use Symfony\Component\Security\Http\Event\TokenDeauthenticatedEvent;

/**
 * Tells a player why the session ended. Symfony runs the user checker on the user of the session with every
 * request (RefreshedUserCheckerListener), so the session of a blocked account ends with the next click.
 */
#[AsEventListener]
final class DisabledUserListener
{
    public function __invoke(TokenDeauthenticatedEvent $event): void
    {
        $exception = $event->getException();
        if ($exception instanceof CustomUserMessageAccountStatusException && UserChecker::DISABLED_MESSAGE === $exception->getMessageKey()) {
            $event->getRequest()->getSession()->getFlashBag()->add('error', UserChecker::DISABLED_MESSAGE);
        }
    }
}
