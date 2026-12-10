<?php

namespace App\Controller;

use App\Account\AccountMailer;
use App\Account\AvatarImageStorage;
use App\Admin\UserSearch;
use App\Entity\GameParticipant;
use App\Entity\User;
use App\Form\AdminUserType;
use App\Game\GameMatch\MatchMode;
use App\Repository\GameParticipantRepository;
use App\Repository\LoginEventRepository;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Admins see all users and their activity. access_control protects /admin as well.
 */
#[IsGranted(User::ROLE_ADMIN)]
#[Route('/admin')]
final class AdminController extends AbstractController
{
    public const int GAMES_SHOWN = 100;
    public const int LOGINS_SHOWN = 50;

    #[Route('', name: 'admin_users', methods: ['GET'])]
    public function users(UserRepository $users, #[MapQueryString] UserSearch $search = new UserSearch()): Response
    {
        $result = $users->search(trim($search->q), $search->page, UserSearch::PER_PAGE);

        return $this->render('admin/users.html.twig', [
            'search' => $search,
            'rows' => $result['users'],
            'total' => $result['total'],
            'pages' => max(1, (int) ceil($result['total'] / UserSearch::PER_PAGE)),
        ]);
    }

    #[Route('/benutzer/neu', name: 'admin_user_new', methods: ['GET', 'POST'])]
    public function newUser(
        Request $request,
        ClockInterface $clock,
        EntityManagerInterface $entityManager,
        UserPasswordHasherInterface $hasher,
        AccountMailer $mailer,
    ): Response {
        $user = new User($clock->now());
        $form = $this->createForm(AdminUserType::class, $user);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            // Nobody knows this password. The player sets an own one with the link of the invitation.
            $user->setPassword($hasher->hashPassword($user, bin2hex(random_bytes(32))));
            $entityManager->persist($user);
            $entityManager->flush();
            $mailer->sendInvitation($user);
            $this->addFlash('success', \sprintf('Das Konto von %s ist angelegt. Die Einladung ist an %s unterwegs.', $user->getPlayerName(), $user->getEmail()));

            return $this->redirectToRoute('admin_user', ['id' => $user->getId()], Response::HTTP_SEE_OTHER);
        }

        return $this->render('admin/new_user.html.twig', ['form' => $form], new Response(status: $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }

    #[Route('/benutzer/{id}', name: 'admin_user', requirements: ['id' => Requirement::UUID], methods: ['GET'])]
    public function user(User $user, GameParticipantRepository $participants, LoginEventRepository $logins): Response
    {
        $games = array_map(fn (GameParticipant $seat): array => $this->gameRow($seat, $user), $participants->findLatestOf($user, self::GAMES_SHOWN));
        $statistics = $participants->statisticsOf($user);

        return $this->render('admin/user.html.twig', [
            'user' => $user,
            'games' => $games,
            'statistics' => $statistics,
            'winRate' => $statistics['finished'] > 0 ? $statistics['won'] / $statistics['finished'] : null,
            'logins' => $logins->findLatestOf($user, self::LOGINS_SHOWN),
        ]);
    }

    #[Route('/benutzer/{id}/upload', name: 'admin_user_upload', requirements: ['id' => Requirement::UUID], methods: ['POST'])]
    #[IsCsrfTokenValid('admin-user')]
    public function toggleUpload(User $user, EntityManagerInterface $entityManager): Response
    {
        $user->setAvatarUploadAllowed(!$user->isAvatarUploadAllowed());
        $entityManager->flush();
        $this->addFlash('success', $user->isAvatarUploadAllowed()
            ? \sprintf('%s darf jetzt ein eigenes Bild hochladen.', $user->getPlayerName())
            : \sprintf('%s darf kein eigenes Bild mehr verwenden. Ein hochgeladenes Bild ist ausgeblendet.', $user->getPlayerName()));

        return $this->redirectToRoute('admin_user', ['id' => $user->getId()], Response::HTTP_SEE_OTHER);
    }

    #[Route('/benutzer/{id}/sperre', name: 'admin_user_disable', requirements: ['id' => Requirement::UUID], methods: ['POST'])]
    #[IsCsrfTokenValid('admin-user')]
    public function toggleDisabled(User $user, #[CurrentUser] User $admin, EntityManagerInterface $entityManager): Response
    {
        if ($user->getId()->equals($admin->getId())) {
            return $this->refused($user, 'Du kannst dein eigenes Konto nicht deaktivieren.');
        }
        $user->setDisabled(!$user->isDisabled());
        $entityManager->flush();
        $this->addFlash('success', $user->isDisabled()
            ? \sprintf('%s ist deaktiviert und wird beim nächsten Klick abgemeldet.', $user->getPlayerName())
            : \sprintf('%s ist wieder aktiv und kann sich anmelden.', $user->getPlayerName()));

        return $this->redirectToRoute('admin_user', ['id' => $user->getId()], Response::HTTP_SEE_OTHER);
    }

    #[Route('/benutzer/{id}/bestaetigen', name: 'admin_user_verify', requirements: ['id' => Requirement::UUID], methods: ['POST'])]
    #[IsCsrfTokenValid('admin-user')]
    public function verify(User $user, EntityManagerInterface $entityManager): Response
    {
        $user->markVerified();
        $entityManager->flush();
        $this->addFlash('success', \sprintf('Die E-Mail-Adresse von %s gilt jetzt als bestätigt.', $user->getPlayerName()));

        return $this->redirectToRoute('admin_user', ['id' => $user->getId()], Response::HTTP_SEE_OTHER);
    }

    #[Route('/benutzer/{id}/rolle', name: 'admin_user_role', requirements: ['id' => Requirement::UUID], methods: ['POST'])]
    #[IsCsrfTokenValid('admin-user')]
    public function toggleAdmin(User $user, #[CurrentUser] User $admin, EntityManagerInterface $entityManager): Response
    {
        // An admin cannot lock out the last admin this way: another admin has to remove the role.
        if ($user->getId()->equals($admin->getId())) {
            return $this->refused($user, 'Du kannst dir die Admin-Rolle nicht selbst entziehen.');
        }
        $user->setAdmin(!$user->isAdmin());
        $entityManager->flush();
        $this->addFlash('success', $user->isAdmin()
            ? \sprintf('%s ist jetzt Admin.', $user->getPlayerName())
            : \sprintf('%s ist jetzt Spieler ohne Admin-Rechte.', $user->getPlayerName()));

        return $this->redirectToRoute('admin_user', ['id' => $user->getId()], Response::HTTP_SEE_OTHER);
    }

    #[Route('/benutzer/{id}/bild-entfernen', name: 'admin_user_remove_image', requirements: ['id' => Requirement::UUID], methods: ['POST'])]
    #[IsCsrfTokenValid('admin-user')]
    public function removeImage(User $user, AvatarImageStorage $images, EntityManagerInterface $entityManager): Response
    {
        $images->delete($user->getAvatarImage());
        $user->setAvatarImage(null);
        $entityManager->flush();
        $this->addFlash('success', \sprintf('Das Bild von %s ist gelöscht. Jetzt erscheint wieder die Katze.', $user->getPlayerName()));

        return $this->redirectToRoute('admin_user', ['id' => $user->getId()], Response::HTTP_SEE_OTHER);
    }

    private function refused(User $user, string $message): Response
    {
        $this->addFlash('error', $message);

        return $this->redirectToRoute('admin_user', ['id' => $user->getId()], Response::HTTP_SEE_OTHER);
    }

    /**
     * @return array<string, mixed>
     */
    private function gameRow(GameParticipant $seat, User $user): array
    {
        $game = $seat->getGame();
        $others = $game->getParticipants()->filter(static fn (GameParticipant $other): bool => $other->getSeatId() !== $seat->getSeatId());
        $winners = $game->getParticipants()->filter(static fn (GameParticipant $other): bool => true === $other->isWon());
        $settings = $game->getMatch()->settings;

        return [
            'createdAt' => $game->getCreatedAt(),
            'mode' => match ($settings->mode) {
                MatchMode::SingleRound => 'Eine Runde',
                MatchMode::RoundCount => \sprintf('%d Runden', $settings->roundCount),
                MatchMode::ScoreLimit => \sprintf('Bis %d Punkte', $settings->scoreLimit),
            },
            'others' => array_map(static fn (GameParticipant $other): string => $other->getName().($other->isBot() ? ' (Bot)' : ''), array_values($others->toArray())),
            'finished' => null !== $game->getFinishedAt(),
            'winners' => array_map(static fn (GameParticipant $winner): string => $winner->isOf($user) ? $user->getPlayerName() : $winner->getName(), array_values($winners->toArray())),
            'won' => true === $seat->isWon(),
            'penaltyPoints' => $seat->getPenaltyPoints(),
        ];
    }
}
