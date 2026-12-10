<?php

namespace App\Account;

use App\Entity\User;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\UriSigner;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Sends the mails with signed links: email confirmation and password reset.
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
