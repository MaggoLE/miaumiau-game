<?php

namespace App\Tests\Controller;

use App\Entity\LoginEvent;
use App\Entity\User;
use App\Tests\ResetsDatabase;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Mailer\Event\MessageEvent;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

final class AccountTest extends WebTestCase
{
    use ClockSensitiveTrait;
    use ResetsDatabase;

    private const string PASSWORD = 'Kater-Karlo-2026';

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        self::resetDatabase();
        self::mockTime('2026-12-10 12:00:00');
    }

    public function testRegistrationSendsAConfirmationLink(): void
    {
        $this->register('anna@example.com', 'Anna');

        self::assertResponseRedirects('/registrieren/mail-verschickt');
        self::assertEmailCount(1);
        $email = self::getMailerMessage();
        self::assertNotNull($email);
        self::assertEmailAddressContains($email, 'to', 'anna@example.com');
        self::assertEmailTextBodyContains($email, '/konto/bestaetigen?');

        $user = $this->user('anna@example.com');
        self::assertSame('Anna', $user->getPlayerName());
        self::assertFalse($user->isVerified());
        self::assertSame(['ROLE_USER'], $user->getRoles());
        self::assertNotSame(self::PASSWORD, $user->getPassword());
    }

    public function testRegistrationInformsTheAdmins(): void
    {
        $chef = $this->createVerifiedUser('chef@example.com', 'Chefkatze');
        $chef->setAdmin(true);
        $blocked = $this->createVerifiedUser('blocked@example.com', 'Blockiert');
        $blocked->setAdmin(true);
        $blocked->setDisabled(true);
        $this->createVerifiedUser('bert@example.com', 'Bert');
        $this->entityManager()->flush();

        $this->register('anna@example.com', 'Anna');

        // The confirmation link for Anna, and one mail for the only active admin
        self::assertEmailCount(2);
        $email = self::getMailerMessage(1);
        self::assertInstanceOf(Email::class, $email);
        self::assertSame(['chef@example.com'], array_map(static fn (Address $to): string => $to->getAddress(), $email->getTo()));
        self::assertEmailSubjectContains($email, 'Anna');
        self::assertEmailTextBodyContains($email, '/admin/benutzer/'.$this->user('anna@example.com')->getId());
        self::assertEmailTextBodyNotContains($email, 'anna@example.com');
        self::assertEmailHtmlBodyNotContains($email, 'anna@example.com');
        // The confirmation link would let an admin confirm a foreign address without a login
        self::assertEmailTextBodyNotContains($email, '/konto/bestaetigen');
    }

    public function testRegistrationWorksWhenTheMailToAnAdminFails(): void
    {
        $this->createVerifiedUser('chef@example.com', 'Chefkatze')->setAdmin(true);
        $this->createVerifiedUser('zweite@example.com', 'Zweite')->setAdmin(true);
        $this->entityManager()->flush();
        $this->client->disableReboot();
        $delivered = [];
        self::getContainer()->get('event_dispatcher')->addListener(MessageEvent::class, static function (MessageEvent $event) use (&$delivered): void {
            $recipient = $event->getEnvelope()->getRecipients()[0]->getAddress();
            if ('chef@example.com' === $recipient) {
                throw new TransportException('The mailbox is full.');
            }
            $delivered[] = $recipient;
        });

        $this->register('anna@example.com', 'Anna');

        self::assertResponseRedirects('/registrieren/mail-verschickt');
        self::assertSame(['anna@example.com', 'zweite@example.com'], $delivered);
    }

    public function testLoginNeedsAConfirmedEmailAddress(): void
    {
        $this->register('anna@example.com', 'Anna');
        $link = $this->confirmationLink();

        $this->login('anna@example.com', self::PASSWORD);
        $this->client->followRedirect();
        self::assertSelectorTextContains('.form-error', 'Bitte bestätige zuerst deine E-Mail-Adresse');
        self::assertNull($this->user('anna@example.com')->getLastLoginAt());

        $this->client->request('GET', $link);
        self::assertResponseRedirects('/anmelden');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.notice-success', 'Deine E-Mail-Adresse ist bestätigt');

        $this->login('Anna@Example.com', self::PASSWORD);
        self::assertResponseRedirects('/');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.account-name', 'Anna');

        $user = $this->user('anna@example.com');
        self::assertTrue($user->isVerified());
        self::assertEquals(new \DateTimeImmutable('2026-12-10 12:00:00'), $user->getLastLoginAt());
    }

    public function testConfirmationLinkExpiresAfter24Hours(): void
    {
        $this->register('anna@example.com', 'Anna');
        $link = $this->confirmationLink();

        self::mockTime('+25 hours');
        $this->client->request('GET', $link);

        self::assertResponseStatusCodeSame(400);
        self::assertSelectorTextContains('h1', 'Der Link funktioniert nicht');
        self::assertFalse($this->user('anna@example.com')->isVerified());
    }

    public function testConfirmationLinkCannotBeChanged(): void
    {
        $this->register('anna@example.com', 'Anna');
        $this->register('bert@example.com', 'Bert');
        $bert = $this->user('bert@example.com');

        $link = preg_replace('/id=[^&]+/', 'id='.$bert->getId(), $this->confirmationLink(0));
        $this->client->request('GET', (string) $link);

        self::assertResponseStatusCodeSame(400);
        self::assertFalse($this->user('bert@example.com')->isVerified());
    }

    public function testEmailAndPlayerNameAreUnique(): void
    {
        $this->register('anna@example.com', 'Anna');

        $this->register('ANNA@example.com', 'aNNa');

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('form', 'Diese E-Mail-Adresse ist schon registriert.');
        self::assertSelectorTextContains('form', 'Dieser Spielername ist schon vergeben.');
        // Only the mail of the first registration
        self::assertCount(1, self::getMailerMessages());
    }

    public function testNobodyCanTakeTheNameOfDeletedPlayers(): void
    {
        $this->register('anna@example.com', 'gelöschter SPIELER');

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('form', 'Dieser Spielername ist schon vergeben.');
    }

    public function testWeakPasswordsAndInvalidNamesAreRejected(): void
    {
        $this->register('anna@example.com', '!x', 'kurz');

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('form', 'Diese Zeichenkette ist zu kurz');
        self::assertSelectorTextContains('form', 'muss mit einem Buchstaben oder einer Ziffer beginnen');
        self::assertCount(0, $this->entityManager()->getRepository(User::class)->findAll());
    }

    public function testLoginLogRecordsSuccessAndFailure(): void
    {
        $this->createVerifiedUser('anna@example.com', 'Anna');

        $this->login('anna@example.com', 'falsch');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.form-error', 'Fehlerhafte Zugangsdaten');

        self::mockTime('+1 minute');
        $this->login('anna@example.com', self::PASSWORD);

        $events = $this->entityManager()->getRepository(LoginEvent::class)->findBy([], ['id' => 'ASC']);
        self::assertCount(2, $events);
        self::assertFalse($events[0]->isSuccess());
        self::assertTrue($events[1]->isSuccess());
        self::assertSame('127.0.0.0', $events[1]->getIpAddress());
        self::assertSame('Symfony BrowserKit', $events[1]->getUserAgent());
    }

    public function testFailedLoginsOfUnknownAddressesAreNotLogged(): void
    {
        $this->login('niemand@example.com', 'egal');

        self::assertCount(0, $this->entityManager()->getRepository(LoginEvent::class)->findAll());
    }

    public function testLoginIsThrottledAfterFiveFailures(): void
    {
        $this->createVerifiedUser('anna@example.com', 'Anna');
        for ($i = 0; $i < 5; ++$i) {
            $this->login('anna@example.com', 'falsch');
        }

        $this->login('anna@example.com', self::PASSWORD);
        $this->client->followRedirect();

        self::assertSelectorTextContains('.form-error', 'Zu viele fehlgeschlagene Anmeldeversuche');
    }

    public function testRememberMeSetsACookieFor30Days(): void
    {
        $this->createVerifiedUser('anna@example.com', 'Anna');

        $this->login('anna@example.com', self::PASSWORD, rememberMe: true);

        $cookie = $this->client->getCookieJar()->get('REMEMBERME');
        self::assertNotNull($cookie);
        self::assertSame(new \DateTimeImmutable('2026-12-10 12:00:00 +30 days')->getTimestamp(), (int) $cookie->getExpiresTime());
    }

    public function testLogout(): void
    {
        $this->createVerifiedUser('anna@example.com', 'Anna');
        $this->login('anna@example.com', self::PASSWORD);

        $crawler = $this->client->request('GET', '/');
        $this->client->submit($crawler->selectButton('Abmelden')->form());
        $this->client->followRedirect();

        self::assertSelectorExists('.account-nav a[href="/anmelden"]');
    }

    public function testResendingTheConfirmationGivesTheSameAnswerForEveryAddress(): void
    {
        $this->register('anna@example.com', 'Anna');
        $this->createVerifiedUser('bert@example.com', 'Bert');

        foreach (['anna@example.com', 'bert@example.com', 'niemand@example.com'] as $address) {
            $crawler = $this->client->request('GET', '/konto/bestaetigung-anfordern');
            $this->client->submit($crawler->selectButton('Mail anfordern')->form(['email_request[email]' => $address]));
            self::assertResponseRedirects('/registrieren/mail-verschickt');
        }

        // The registration mail and one new mail for the unconfirmed address
        self::assertEmailCount(2);
    }

    public function testResendingTheConfirmationIsLimitedToThreeMailsPerHour(): void
    {
        $this->register('anna@example.com', 'Anna');

        for ($i = 0; $i < 5; ++$i) {
            $crawler = $this->client->request('GET', '/konto/bestaetigung-anfordern');
            $this->client->submit($crawler->selectButton('Mail anfordern')->form(['email_request[email]' => 'anna@example.com']));
        }

        self::assertCount(1 + 3, self::getMailerMessages());
    }

    private function register(string $email, string $playerName, string $password = self::PASSWORD): void
    {
        $crawler = $this->client->request('GET', '/registrieren');
        $this->client->submit($crawler->selectButton('Konto anlegen')->form([
            'registration[email]' => $email,
            'registration[playerName]' => $playerName,
            'registration[plainPassword]' => $password,
        ]));
    }

    public function testLoginLogRecordsTheAddressForwardedByATrustedProxy(): void
    {
        // The live system sets SYMFONY_TRUSTED_PROXIES in .env.local, see docs/hosting.md.
        $_SERVER['SYMFONY_TRUSTED_PROXIES'] = $_ENV['SYMFONY_TRUSTED_PROXIES'] = '127.0.0.1';
        try {
            self::ensureKernelShutdown();
            $this->client = self::createClient(server: ['HTTP_X_FORWARDED_FOR' => '203.0.113.77']);
            $this->createVerifiedUser('anna@example.com', 'Anna');

            $this->login('anna@example.com', self::PASSWORD);
        } finally {
            unset($_SERVER['SYMFONY_TRUSTED_PROXIES'], $_ENV['SYMFONY_TRUSTED_PROXIES']);
            Request::setTrustedProxies([], Request::getTrustedHeaderSet());
        }

        $events = $this->entityManager()->getRepository(LoginEvent::class)->findAll();
        self::assertCount(1, $events);
        self::assertSame('203.0.113.0', $events[0]->getIpAddress());
    }

    private function login(string $email, string $password, bool $rememberMe = false): void
    {
        $crawler = $this->client->request('GET', '/anmelden');
        $form = $crawler->selectButton('Anmelden')->form(['email' => $email, 'password' => $password]);
        if ($rememberMe) {
            $form['_remember_me']->tick();
        }
        $this->client->submit($form);
    }

    private function confirmationLink(int $index = -1): string
    {
        $messages = self::getMailerMessages();
        $email = $messages[$index < 0 ? \count($messages) + $index : $index];
        self::assertInstanceOf(\Symfony\Component\Mime\Email::class, $email);
        self::assertMatchesRegularExpression('#https?://\S+/konto/bestaetigen\?\S+#', (string) $email->getTextBody());
        preg_match('#https?://\S+/konto/bestaetigen\?\S+#', (string) $email->getTextBody(), $match);

        return $match[0];
    }

    private function createVerifiedUser(string $email, string $playerName): User
    {
        $user = new User(new \DateTimeImmutable('2026-12-01'));
        $user->setEmail($email);
        $user->setPlayerName($playerName);
        $user->setPassword(self::getContainer()->get('security.user_password_hasher')->hashPassword($user, self::PASSWORD));
        $user->markVerified();
        $this->entityManager()->persist($user);
        $this->entityManager()->flush();

        return $user;
    }

    private function user(string $email): User
    {
        $this->entityManager()->clear();

        return $this->entityManager()->getRepository(User::class)->findOneBy(['email' => $email]) ?? throw new \LogicException('No such user.');
    }

    private function entityManager(): EntityManagerInterface
    {
        return self::getContainer()->get(EntityManagerInterface::class);
    }
}
