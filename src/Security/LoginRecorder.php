<?php

namespace App\Security;

use App\Entity\LoginEvent;
use App\Entity\User;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\IpUtils;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Event\LoginFailureEvent;
use Symfony\Component\Security\Http\Event\LoginSuccessEvent;

/**
 * Writes the login log and the time of the last login. Failed attempts are only logged for existing users.
 */
final readonly class LoginRecorder
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private UserRepository $users,
        private ClockInterface $clock,
    ) {
    }

    #[AsEventListener]
    public function onLoginSuccess(LoginSuccessEvent $event): void
    {
        $user = $event->getUser();
        if (!$user instanceof User) {
            return;
        }
        $now = $this->clock->now();
        $user->setLastLoginAt($now);
        $this->record($user, true, $event->getRequest());
    }

    #[AsEventListener]
    public function onLoginFailure(LoginFailureEvent $event): void
    {
        $badge = $event->getPassport()?->getBadge(UserBadge::class);
        if (!$badge instanceof UserBadge) {
            return;
        }
        $user = $this->users->findOneByEmail($badge->getUserIdentifier());
        if (null !== $user) {
            $this->record($user, false, $event->getRequest());
        }
    }

    private function record(User $user, bool $success, Request $request): void
    {
        $ip = $request->getClientIp();
        $userAgent = $request->headers->get('User-Agent');

        $this->entityManager->persist(new LoginEvent(
            $user,
            $this->clock->now(),
            $success,
            null === $ip ? null : IpUtils::anonymize($ip, 1, 10),
            null === $userAgent ? null : mb_substr($userAgent, 0, 255),
        ));
        $this->entityManager->flush();
    }
}
