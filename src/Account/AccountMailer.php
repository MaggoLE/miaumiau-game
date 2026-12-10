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
 * Sends the mails with signed links: email confirmation for now.
 */
final readonly class AccountMailer
{
    public const string VERIFICATION_LIFETIME = 'PT24H';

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

    public static function emailCheck(string $email): string
    {
        return substr(hash('sha256', $email), 0, 16);
    }
}
