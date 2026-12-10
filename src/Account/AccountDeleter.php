<?php

namespace App\Account;

use App\Entity\User;
use App\Repository\GameRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Deletes an account. The games stay, with "Gelöschter Spieler" at the seat of the account.
 * The login log goes with the account (ON DELETE CASCADE).
 */
final readonly class AccountDeleter
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private GameRepository $games,
        private AvatarImageStorage $images,
    ) {
    }

    public function delete(User $user): void
    {
        foreach ($this->games->findAllOf($user) as $game) {
            $game->removeUser($user);
        }
        $image = $user->getAvatarImage();
        $this->entityManager->remove($user);
        $this->entityManager->flush();
        // The file goes only after the database change, so a failed flush keeps a working account.
        $this->images->delete($image);
    }
}
