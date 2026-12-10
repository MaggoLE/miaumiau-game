<?php

namespace App\Security;

use App\Entity\User;
use App\Repository\GameRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Security\Http\Event\LoginSuccessEvent;

/**
 * When a guest logs in, the account takes over the games of the guest session.
 */
final readonly class GuestGameClaimer
{
    public function __construct(
        private GameRepository $games,
        private EntityManagerInterface $entityManager,
    ) {
    }

    #[AsEventListener]
    public function onLoginSuccess(LoginSuccessEvent $event): void
    {
        $user = $event->getUser();
        $request = $event->getRequest();
        if (!$user instanceof User || !$request->hasSession()) {
            return;
        }

        $claimed = false;
        foreach ($request->getSession()->get('players', []) as $gameId => $playerId) {
            $game = $this->games->find($gameId);
            if (null !== $game && \is_string($playerId) && $game->assignSeatToUser($playerId, $user)) {
                $claimed = true;
            }
        }
        if ($claimed) {
            $this->entityManager->flush();
        }
    }
}
