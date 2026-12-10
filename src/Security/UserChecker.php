<?php

namespace App\Security;

use App\Entity\User;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAccountStatusException;
use Symfony\Component\Security\Core\User\UserCheckerInterface;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * A user can only log in after confirming the email address, and only while the account is not blocked.
 */
final class UserChecker implements UserCheckerInterface
{
    public const string DISABLED_MESSAGE = 'Dein Konto ist deaktiviert. Bei Fragen wende dich an das Miaumiau-Team.';

    public function checkPreAuth(UserInterface $user): void
    {
    }

    /**
     * Runs after the password check, so that the message does not tell strangers which addresses are registered.
     */
    public function checkPostAuth(UserInterface $user, ?TokenInterface $token = null): void
    {
        if ($user instanceof User && $user->isDisabled()) {
            throw new CustomUserMessageAccountStatusException(self::DISABLED_MESSAGE);
        }
        if ($user instanceof User && !$user->isVerified()) {
            throw new CustomUserMessageAccountStatusException('Bitte bestätige zuerst deine E-Mail-Adresse. Den Link haben wir dir per E-Mail geschickt.');
        }
    }
}
