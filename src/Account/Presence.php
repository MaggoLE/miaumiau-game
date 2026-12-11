<?php

namespace App\Account;

use App\Entity\Game;
use App\Entity\User;
use App\Table\LiveUpdates;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

/**
 * The online status of registered players. Every open page of a logged-in player sends a sign of life
 * (presence_controller.js), and the page of a running game sends its game. Without a sign of life for
 * ONLINE_SECONDS the player is offline. Closing the page sends a last sign that makes the player
 * offline at once.
 */
final readonly class Presence
{
    /** The browser sends a sign of life at this interval. */
    public const int PING_SECONDS = 25;

    /** Two missed signs of life and some delay of the network */
    public const int ONLINE_SECONDS = 60;

    public function __construct(
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
        private LiveUpdates $live,
    ) {
    }

    /**
     * @param Game|null $game the game on the page, if the player is seated and the match is running
     */
    public function seen(User $user, ?Game $game): void
    {
        $before = $this->status($user);
        $gameId = null !== $game && null !== $game->seatOfUser($user) && !$game->getMatch()->isOver() ? (string) $game->getId() : null;
        $user->setPresence($this->clock->now(), $gameId);
        $this->save($user, $before);
    }

    public function gone(User $user): void
    {
        $before = $this->status($user);
        $user->setPresence(null, null);
        $this->save($user, $before);
    }

    public function status(User $user): PresenceStatus
    {
        $lastSeen = $user->getLastSeenAt();
        if (null === $lastSeen || $lastSeen < $this->clock->now()->modify(\sprintf('-%d seconds', self::ONLINE_SECONDS))) {
            return PresenceStatus::Offline;
        }

        return null === $user->getPresenceGameId() ? PresenceStatus::Available : PresenceStatus::Playing;
    }

    /**
     * @param list<User> $users
     *
     * @return list<array{user: User, status: PresenceStatus}> sorted by status, then by name as given
     */
    public function list(array $users): array
    {
        $list = array_map(fn (User $user): array => ['user' => $user, 'status' => $this->status($user)], $users);
        $order = array_flip(array_map(static fn (PresenceStatus $status): string => $status->value, PresenceStatus::cases()));
        usort($list, static fn (array $a, array $b): int => $order[$a['status']->value] <=> $order[$b['status']->value]);

        return $list;
    }

    private function save(User $user, PresenceStatus $before): void
    {
        $this->entityManager->flush();
        if ($user->isShowPresence() && $this->status($user) !== $before) {
            $this->live->lobbyChanged();
        }
    }
}
