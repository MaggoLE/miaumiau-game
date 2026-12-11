<?php

namespace App\Account;

use App\Entity\User;
use App\Repository\GameRepository;
use App\Repository\GameTableRepository;
use App\Table\TableManager;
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
        private GameTableRepository $tables,
        private TableManager $tableManager,
        private AvatarImageStorage $images,
    ) {
    }

    public function delete(User $user): void
    {
        // A seat in a waiting room would take the name into the game. The host's table closes.
        foreach ($this->tables->findWaitingOf($user) as $table) {
            $this->tableManager->leave($table, (string) $table->seatOfUser($user));
        }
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
