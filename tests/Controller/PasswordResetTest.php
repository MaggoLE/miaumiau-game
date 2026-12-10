<?php

namespace App\Tests\Controller;

use App\Entity\User;
use App\Tests\ResetsDatabase;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Mime\Email;

final class PasswordResetTest extends WebTestCase
{
    use ClockSensitiveTrait;
    use ResetsDatabase;

    private const string OLD_PASSWORD = 'Kater-Karlo-2026';
    private const string NEW_PASSWORD = 'Mieze-Minka-2027';

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        self::resetDatabase();
        self::mockTime('2026-12-10 12:00:00');
    }

    public function testResetLinkSetsANewPassword(): void
    {
        $this->createUser('anna@example.com');

        $this->requestLink('Anna@Example.com');
        $link = $this->resetLink();
        $this->setPassword($link, self::NEW_PASSWORD);

        self::assertResponseRedirects('/anmelden');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.notice-success', 'Dein neues Passwort ist gespeichert.');

        $this->login('anna@example.com', self::OLD_PASSWORD);
        self::assertResponseRedirects('/anmelden');
        $this->login('anna@example.com', self::NEW_PASSWORD);
        self::assertResponseRedirects('/');
    }

    public function testLinkWorksOnlyOnce(): void
    {
        $this->createUser('anna@example.com');
        $this->requestLink('anna@example.com');
        $link = $this->resetLink();
        $this->setPassword($link, self::NEW_PASSWORD);

        $this->client->request('GET', $link);

        self::assertResponseStatusCodeSame(400);
        self::assertSelectorTextContains('h1', 'Der Link funktioniert nicht');
    }

    public function testLinkExpiresAfterOneHour(): void
    {
        $this->createUser('anna@example.com');
        $this->requestLink('anna@example.com');
        $link = $this->resetLink();

        self::mockTime('+61 minutes');
        $this->client->request('GET', $link);

        self::assertResponseStatusCodeSame(400);
    }

    public function testLinkCannotBeUsedForAnotherUser(): void
    {
        $this->createUser('anna@example.com');
        $bert = $this->createUser('bert@example.com', 'Bert');
        $this->requestLink('anna@example.com');

        $this->client->request('GET', (string) preg_replace('/id=[^&]+/', 'id='.$bert->getId(), $this->resetLink()));

        self::assertResponseStatusCodeSame(400);
    }

    public function testPasswordsMustMatchAndBeStrong(): void
    {
        $this->createUser('anna@example.com');
        $this->requestLink('anna@example.com');
        $link = $this->resetLink();

        $crawler = $this->client->request('GET', $link);
        $this->client->submit($crawler->selectButton('Passwort speichern')->form([
            'new_password[plainPassword][first]' => self::NEW_PASSWORD,
            'new_password[plainPassword][second]' => 'etwas anderes',
        ]));
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('form', 'Die beiden Passwörter stimmen nicht überein.');

        $this->setPassword($link, 'kurz');
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('form', 'Diese Zeichenkette ist zu kurz');
    }

    public function testEveryAddressGetsTheSameAnswer(): void
    {
        $this->createUser('anna@example.com');

        $this->requestLink('niemand@example.com');
        self::assertResponseRedirects('/passwort-vergessen/mail-verschickt');
        self::assertEmailCount(0);

        $this->requestLink('anna@example.com');
        self::assertResponseRedirects('/passwort-vergessen/mail-verschickt');
        self::assertEmailCount(1);
    }

    public function testAtMostThreeMailsPerHour(): void
    {
        $this->createUser('anna@example.com');

        for ($i = 0; $i < 5; ++$i) {
            $this->requestLink('anna@example.com');
        }

        self::assertCount(3, self::getMailerMessages());
    }

    public function testResetConfirmsTheEmailAddress(): void
    {
        $this->createUser('anna@example.com', verified: false);
        $this->requestLink('anna@example.com');
        $this->setPassword($this->resetLink(), self::NEW_PASSWORD);

        $this->login('anna@example.com', self::NEW_PASSWORD);
        self::assertResponseRedirects('/');
    }

    public function testLoginPageLinksToTheResetForm(): void
    {
        $this->client->request('GET', '/anmelden');

        self::assertSelectorExists('a.forgot-link[href="/passwort-vergessen"]');
    }

    private function requestLink(string $email): void
    {
        $crawler = $this->client->request('GET', '/passwort-vergessen');
        $this->client->submit($crawler->selectButton('Link anfordern')->form(['email_request[email]' => $email]));
    }

    private function resetLink(): string
    {
        $messages = self::getMailerMessages();
        $email = end($messages);
        self::assertInstanceOf(Email::class, $email);
        self::assertSame('Neues Passwort für Miaumiau', $email->getSubject());
        self::assertSame(1, preg_match('#https?://\S+/passwort-neu\?\S+#', (string) $email->getTextBody(), $match));

        return $match[0];
    }

    private function setPassword(string $link, string $password): void
    {
        $crawler = $this->client->request('GET', $link);
        $this->client->submit($crawler->selectButton('Passwort speichern')->form([
            'new_password[plainPassword][first]' => $password,
            'new_password[plainPassword][second]' => $password,
        ]));
    }

    private function login(string $email, string $password): void
    {
        $crawler = $this->client->request('GET', '/anmelden');
        $this->client->submit($crawler->selectButton('Anmelden')->form(['email' => $email, 'password' => $password]));
    }

    private function createUser(string $email, string $playerName = 'Anna', bool $verified = true): User
    {
        $user = new User(new \DateTimeImmutable('2026-12-01'));
        $user->setEmail($email);
        $user->setPlayerName($playerName);
        $user->setPassword(self::getContainer()->get('security.user_password_hasher')->hashPassword($user, self::OLD_PASSWORD));
        if ($verified) {
            $user->markVerified();
        }
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $entityManager->persist($user);
        $entityManager->flush();

        return $user;
    }
}
