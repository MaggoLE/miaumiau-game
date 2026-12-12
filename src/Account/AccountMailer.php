<?php

namespace App\Account;

use App\Entity\User;
use App\Repository\UserRepository;
use Psr\Log\LoggerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\UriSigner;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Sends the mails of the accounts: signed links for the players, and the notice of a registration for the admins.
 */
final readonly class AccountMailer
{
    public const string VERIFICATION_LIFETIME = 'PT24H';
    public const string PASSWORD_RESET_LIFETIME = 'PT1H';
    public const string INVITATION_LIFETIME = 'P7D';

    public function __construct(
        private MailerInterface $mailer,
        private UriSigner $uriSigner,
        private UrlGeneratorInterface $urlGenerator,
        #[Autowire(env: 'MAILER_SENDER')]
        private string $sender,
        private UserRepository $users,
        private LoggerInterface $logger,
    ) {
    }

    public function sendVerification(User $user): void
    {
        $url = $this->uriSigner->sign(
            $this->urlGenerator->generate('app_verify_email', [
                'id' => (string) $user->getId(),
                // The link only works for the address it was sent to.
                'check' => self::emailCheck($user->getEmail()),
            ], UrlGeneratorInterface::ABSOLUTE_URL),
            new \DateInterval(self::VERIFICATION_LIFETIME),
        );

        $this->mailer->send((new TemplatedEmail())
            ->from(Address::create($this->sender))
            ->to(new Address($user->getEmail(), $user->getPlayerName()))
            ->subject('Bestätige deine E-Mail-Adresse für Miaumiau')
            ->htmlTemplate('email/verify.html.twig')
            ->textTemplate('email/verify.txt.twig')
            ->context(['playerName' => $user->getPlayerName(), 'url' => $url]));
    }

    /**
     * Tells every active admin about a new account. The mail has no email address of the player, the admin area shows it.
     */
    public function sendRegistrationNotice(User $user): void
    {
        $url = $this->urlGenerator->generate('admin_user', ['id' => (string) $user->getId()], UrlGeneratorInterface::ABSOLUTE_URL);

        // One mail per admin, so that the admins do not see the addresses of each other
        foreach ($this->users->findActiveAdmins() as $admin) {
            try {
                $this->mailer->send((new TemplatedEmail())
                    ->from(Address::create($this->sender))
                    ->to(new Address($admin->getEmail(), $admin->getPlayerName()))
                    ->subject(\sprintf('Neue Registrierung bei Miaumiau: %s', $user->getPlayerName()))
                    ->htmlTemplate('email/registration_notice.html.twig')
                    ->textTemplate('email/registration_notice.txt.twig')
                    ->context(['adminName' => $admin->getPlayerName(), 'playerName' => $user->getPlayerName(), 'url' => $url]));
            } catch (TransportExceptionInterface $exception) {
                // The account exists already, so a failed notice must not break the registration.
                $this->logger->error('The notice of a registration could not be sent to an admin.', ['exception' => $exception, 'admin' => (string) $admin->getId()]);
            }
        }
    }

    /**
     * Sends the confirmation link for a new email address to that new address.
     */
    public function sendEmailChange(User $user): void
    {
        $newEmail = $user->getPendingEmail() ?? throw new \LogicException('The user has no new email address.');
        $url = $this->uriSigner->sign(
            $this->urlGenerator->generate('app_confirm_email_change', [
                'id' => (string) $user->getId(),
                'check' => self::emailCheck($newEmail),
            ], UrlGeneratorInterface::ABSOLUTE_URL),
            new \DateInterval(self::VERIFICATION_LIFETIME),
        );

        $this->mailer->send((new TemplatedEmail())
            ->from(Address::create($this->sender))
            ->to(new Address($newEmail, $user->getPlayerName()))
            ->subject('Bestätige deine neue E-Mail-Adresse für Miaumiau')
            ->htmlTemplate('email/email_change.html.twig')
            ->textTemplate('email/email_change.txt.twig')
            ->context(['playerName' => $user->getPlayerName(), 'url' => $url]));
    }

    public function sendPasswordReset(User $user): void
    {
        $url = $this->passwordLink($user, self::PASSWORD_RESET_LIFETIME);

        $this->mailer->send((new TemplatedEmail())
            ->from(Address::create($this->sender))
            ->to(new Address($user->getEmail(), $user->getPlayerName()))
            ->subject('Neues Passwort für Miaumiau')
            ->htmlTemplate('email/reset_password.html.twig')
            ->textTemplate('email/reset_password.txt.twig')
            ->context(['playerName' => $user->getPlayerName(), 'url' => $url]));
    }

    public static function emailCheck(string $email): string
    {
        return substr(hash('sha256', $email), 0, 16);
    }

    public static function passwordCheck(User $user): string
    {
        return substr(hash('sha256', $user->getPassword()), 0, 16);
    }

    /**
     * Invites a user that an admin created. The link sets the first password and confirms the address.
     */
    public function sendInvitation(User $user): void
    {
        $this->mailer->send((new TemplatedEmail())
            ->from(Address::create($this->sender))
            ->to(new Address($user->getEmail(), $user->getPlayerName()))
            ->subject('Dein Konto bei Miaumiau')
            ->htmlTemplate('email/invitation.html.twig')
            ->textTemplate('email/invitation.txt.twig')
            ->context(['playerName' => $user->getPlayerName(), 'url' => $this->passwordLink($user, self::INVITATION_LIFETIME)]));
    }

    private function passwordLink(User $user, string $lifetime): string
    {
        return $this->uriSigner->sign(
            $this->urlGenerator->generate('app_reset_password', [
                'id' => (string) $user->getId(),
                // The link stops working when the password changes, so it can be used only once.
                'check' => self::passwordCheck($user),
            ], UrlGeneratorInterface::ABSOLUTE_URL),
            new \DateInterval($lifetime),
        );
    }
}
