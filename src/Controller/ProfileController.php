<?php

namespace App\Controller;

use App\Account\AccountDeleter;
use App\Account\AccountMailer;
use App\Account\Avatar;
use App\Account\AvatarImageStorage;
use App\Entity\User;
use App\Table\LiveUpdates;
use App\Form\AvatarImageType;
use App\Form\AvatarType;
use App\Form\DeleteAccountType;
use App\Form\EmailChangeType;
use App\Form\PasswordChangeType;
use App\Form\PlayerNameType;
use App\Repository\GameRepository;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\UriSigner;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;

/**
 * The profile page has one form per topic. Only the submitted form is handled.
 */
final class ProfileController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    #[Route('/profil', name: 'app_profile', methods: ['GET', 'POST'])]
    public function profile(
        #[CurrentUser] User $user,
        Request $request,
        AvatarImageStorage $images,
        UserRepository $users,
        GameRepository $games,
        UserPasswordHasherInterface $hasher,
        AccountMailer $mailer,
        #[Autowire(service: 'limiter.account_mail')]
        RateLimiterFactoryInterface $accountMailLimiter,
    ): Response {
        $avatarForm = $this->container->get('form.factory')->createNamed('avatar', AvatarType::class, $user->getAvatar()->toArray());
        $imageForm = $this->container->get('form.factory')->createNamed('avatar_image', AvatarImageType::class);
        $nameForm = $this->container->get('form.factory')->createNamed('player_name', PlayerNameType::class, ['playerName' => $user->getPlayerName()]);
        $emailForm = $this->container->get('form.factory')->createNamed('email_change', EmailChangeType::class);
        $passwordForm = $this->container->get('form.factory')->createNamed('password_change', PasswordChangeType::class);

        if ($this->submitted($avatarForm, $request)) {
            $user->setAvatar(Avatar::fromArray($avatarForm->getData()));
            $this->removeImage($user, $images);

            return $this->saved('Dein Avatar ist gespeichert.');
        }

        if ($user->isAvatarUploadAllowed() && $this->submitted($imageForm, $request)) {
            $name = $images->store($imageForm->get('image')->getData());
            $this->removeImage($user, $images);
            $user->setAvatarImage($name);

            return $this->saved('Dein Bild ist gespeichert.');
        }

        $nameForm->handleRequest($request);
        if ($nameForm->isSubmitted() && $nameForm->isValid()) {
            $playerName = trim($nameForm->get('playerName')->getData());
            $taken = User::canonicalName($playerName) !== User::canonicalName($user->getPlayerName()) && $users->isPlayerNameTaken($playerName);
            if ($taken) {
                $nameForm->get('playerName')->addError(new FormError('Dieser Spielername ist schon vergeben.'));
            } else {
                $user->setPlayerName($playerName);
                foreach ($games->findRunningOf($user) as $game) {
                    $game->renameSeatOfUser($user);
                }

                return $this->saved('Dein Spielername ist gespeichert.');
            }
        }

        $emailForm->handleRequest($request);
        if ($emailForm->isSubmitted() && $emailForm->isValid()) {
            $email = mb_strtolower(trim($emailForm->get('email')->getData()));
            if ($email === $user->getEmail()) {
                $emailForm->get('email')->addError(new FormError('Das ist schon deine E-Mail-Adresse.'));
            } elseif (null !== $users->findOneByEmail($email)) {
                $emailForm->get('email')->addError(new FormError('Diese E-Mail-Adresse ist schon registriert.'));
            } elseif (!$accountMailLimiter->create($email)->consume()->isAccepted()) {
                // The limit protects the owner of the address from mails that somebody else requests.
                $emailForm->get('email')->addError(new FormError('An diese Adresse sind schon mehrere Mails unterwegs. Versuche es in einer Stunde noch einmal.'));
            } else {
                $user->setPendingEmail($email);
                $this->entityManager->flush();
                $mailer->sendEmailChange($user);

                return $this->saved(\sprintf('Wir haben einen Link an %s geschickt. Öffne ihn, um die neue Adresse zu bestätigen.', $email));
            }
        }

        $passwordForm->handleRequest($request);
        if ($passwordForm->isSubmitted() && $passwordForm->isValid()) {
            // The session keeps this user, because the token holds the same object with the new hash.
            // Other sessions and the "Angemeldet bleiben" cookies end.
            $user->setPassword($hasher->hashPassword($user, $passwordForm->get('plainPassword')->getData()));

            return $this->saved('Dein neues Passwort ist gespeichert.');
        }

        // A failed form keeps its input and errors, the page answers with 422 like other invalid forms.
        $failed = array_filter([$avatarForm, $imageForm, $nameForm, $emailForm, $passwordForm], static fn (FormInterface $form): bool => $form->isSubmitted());

        return $this->render('profile/index.html.twig', [
            'avatarForm' => $avatarForm,
            'imageForm' => $imageForm,
            'nameForm' => $nameForm,
            'emailForm' => $emailForm,
            'passwordForm' => $passwordForm,
        ], new Response(status: [] === $failed ? Response::HTTP_OK : Response::HTTP_UNPROCESSABLE_ENTITY));
    }

    #[Route('/profil/loeschen', name: 'app_profile_delete', methods: ['GET', 'POST'])]
    public function delete(#[CurrentUser] User $user, Request $request, AccountDeleter $deleter, Security $security): Response
    {
        $form = $this->createForm(DeleteAccountType::class);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $deleter->delete($user);
            // Ends the session and removes the "Angemeldet bleiben" cookie. The CSRF token of the form was checked already.
            $response = $security->logout(false) ?? $this->redirectToRoute('home');
            $this->addFlash('success', 'Dein Konto ist gelöscht. Deine Spiele bleiben mit „'.User::DELETED_PLAYER_NAME.'“ erhalten.');

            return $response;
        }

        return $this->render('profile/delete.html.twig', ['form' => $form], new Response(status: $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }

    #[Route('/profil/baukasten', name: 'app_profile_use_builder', methods: ['POST'])]
    #[IsCsrfTokenValid('use-builder')]
    public function useBuilder(#[CurrentUser] User $user, AvatarImageStorage $images): Response
    {
        $this->removeImage($user, $images);

        return $this->saved('Du nutzt wieder deine Katze aus dem Baukasten.');
    }

    #[Route('/profil/online-status', name: 'app_profile_presence', methods: ['POST'])]
    #[IsCsrfTokenValid('profile-presence')]
    public function presence(#[CurrentUser] User $user, Request $request, LiveUpdates $live): Response
    {
        $user->setShowPresence($request->request->getBoolean('showPresence'));
        $response = $this->saved($user->isShowPresence() ? 'Die Lobby zeigt jetzt, ob du online bist.' : 'Die Lobby zeigt dich nicht mehr in der Spielerliste.');
        $live->lobbyChanged();

        return $response;
    }

    #[Route('/profil/email-abbrechen', name: 'app_profile_cancel_email', methods: ['POST'])]
    #[IsCsrfTokenValid('cancel-email')]
    public function cancelEmailChange(#[CurrentUser] User $user): Response
    {
        $user->setPendingEmail(null);

        return $this->saved('Die Änderung der E-Mail-Adresse ist abgebrochen.');
    }

    #[Route('/konto/email-bestaetigen', name: 'app_confirm_email_change', methods: ['GET'])]
    public function confirmEmailChange(Request $request, UriSigner $uriSigner, UserRepository $users): Response
    {
        $user = $uriSigner->checkRequest($request) ? $users->find($request->query->getString('id')) : null;
        $pendingEmail = $user?->getPendingEmail();
        if (null === $user || null === $pendingEmail || !hash_equals(AccountMailer::emailCheck($pendingEmail), $request->query->getString('check'))) {
            return $this->render('account/verify_failed.html.twig', response: new Response(status: Response::HTTP_BAD_REQUEST));
        }
        if (null !== $users->findOneByEmail($pendingEmail)) {
            $user->setPendingEmail(null);
            $this->entityManager->flush();
            $this->addFlash('error', 'Diese E-Mail-Adresse gehört inzwischen zu einem anderen Konto. Deine bisherige Adresse bleibt gültig.');

            return $this->redirectToRoute('app_login');
        }

        // Read the session before the change: then the session of this browser holds the changed user and
        // stays. Other sessions of the account end, because the firewall sees a changed login name.
        $current = $this->getUser();
        $user->confirmPendingEmail();
        $this->entityManager->flush();

        if ($current instanceof User && $current->getId()->equals($user->getId())) {
            $this->addFlash('success', \sprintf('Deine E-Mail-Adresse ist jetzt %s.', $user->getEmail()));

            return $this->redirectToRoute('app_profile');
        }
        $this->addFlash('success', \sprintf('Deine E-Mail-Adresse ist jetzt %s. Melde dich bitte mit der neuen Adresse an.', $user->getEmail()));

        return $this->redirectToRoute('app_login');
    }

    private function submitted(FormInterface $form, Request $request): bool
    {
        $form->handleRequest($request);

        return $form->isSubmitted() && $form->isValid();
    }

    private function removeImage(User $user, AvatarImageStorage $images): void
    {
        $images->delete($user->getAvatarImage());
        $user->setAvatarImage(null);
    }

    private function saved(string $message): Response
    {
        $this->entityManager->flush();
        $this->addFlash('success', $message);

        return $this->redirectToRoute('app_profile', status: Response::HTTP_SEE_OTHER);
    }
}
