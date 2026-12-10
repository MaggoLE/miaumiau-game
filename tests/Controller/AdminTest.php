<?php

namespace App\Tests\Controller;

use App\Entity\Game;
use App\Entity\User;
use App\Game\GameMatch\MatchMode;
use App\Game\GameMatch\MatchSettings;
use App\Table\GameManager;
use App\Tests\ResetsDatabase;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Mime\Email;

final class AdminTest extends WebTestCase
{
    use ClockSensitiveTrait;
    use ResetsDatabase;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        self::resetDatabase();
        self::mockTime('2026-12-10 12:00:00');
    }

    public function testOnlyAdminsReachTheAdminArea(): void
    {
        $this->client->request('GET', '/admin');
        self::assertResponseRedirects('/anmelden');

        $player = $this->createUser('anna@example.com', 'Anna');
        $this->client->loginUser($player);
        $this->client->request('GET', '/');
        self::assertSelectorNotExists('.admin-link');
        $this->client->request('GET', '/admin');
        self::assertResponseStatusCodeSame(403);
        $this->client->request('GET', '/admin/benutzer/'.$player->getId());
        self::assertResponseStatusCodeSame(403);
        $this->client->request('POST', '/admin/benutzer/'.$player->getId().'/upload');
        self::assertResponseStatusCodeSame(403);
        self::assertFalse($this->reload($player)->isAvatarUploadAllowed());

        $this->client->loginUser($this->createUser('chef@example.com', 'Chefkatze', admin: true));
        $this->client->request('GET', '/');
        self::assertSelectorExists('.admin-link[href="/admin"]');
        $this->client->request('GET', '/admin');
        self::assertResponseIsSuccessful();
    }

    public function testUserListShowsGamesAndCanBeSearched(): void
    {
        $anna = $this->createUser('anna@example.com', 'Anna');
        $this->createUser('bert@beispiel.de', 'Bert');
        $this->client->loginUser($this->createUser('chef@example.com', 'Chefkatze', admin: true));
        $this->createGame($anna);
        $this->createGame($anna);

        $crawler = $this->client->request('GET', '/admin');
        self::assertCount(3, $crawler->filter('.admin-table tbody tr'));
        $annaRow = $crawler->filter('.admin-table tbody tr')->reduce(static fn ($row): bool => str_contains($row->text(), 'anna@example.com'));
        self::assertSame('2', $annaRow->filter('td.number')->text());
        self::assertSame('Spieler', $annaRow->filter('td')->eq(3)->text());

        $crawler = $this->client->request('GET', '/admin?q=ANN');
        self::assertCount(1, $crawler->filter('.admin-table tbody tr'));
        $crawler = $this->client->request('GET', '/admin?q=beispiel');
        self::assertSame('Bert', $crawler->filter('.admin-table tbody tr a')->text());
        // A % in the search text is a character, not a wildcard.
        $this->client->request('GET', '/admin?q=%25');
        self::assertSelectorTextContains('.admin', 'Keine Benutzer gefunden.');
    }

    public function testUserListHasPages(): void
    {
        $this->client->loginUser($this->createUser('chef@example.com', 'Chefkatze', admin: true));
        for ($i = 1; $i <= 50; ++$i) {
            $user = new User(new \DateTimeImmutable('2026-11-01'));
            $user->setEmail(\sprintf('katze%02d@example.com', $i));
            $user->setPlayerName(\sprintf('Katze %02d', $i));
            $user->setPassword('-');
            $this->entityManager()->persist($user);
        }
        $this->entityManager()->flush();

        $crawler = $this->client->request('GET', '/admin');
        self::assertCount(50, $crawler->filter('.admin-table tbody tr'));
        self::assertSelectorTextContains('.admin-pages', 'Seite 1 von 2');

        $crawler = $this->client->click($crawler->selectLink('Weiter ›')->link());
        self::assertCount(1, $crawler->filter('.admin-table tbody tr'));
        self::assertSelectorTextContains('.admin-pages', 'Seite 2 von 2');

        $this->client->request('GET', '/admin?page=0');
        self::assertResponseStatusCodeSame(404);
        $this->client->request('GET', '/admin?page=abc');
        self::assertResponseStatusCodeSame(404);
    }

    public function testDetailPageShowsGamesStatisticsAndLogins(): void
    {
        $anna = $this->createUser('anna@example.com', 'Anna');
        $won = $this->createGame($anna, new MatchSettings(mode: MatchMode::RoundCount, roundCount: 3));
        $lost = $this->createGame($anna);
        $this->createGame($anna);
        $this->finish($won, annaWins: true, annaPoints: 12);
        $this->finish($lost, annaWins: false, annaPoints: 47);

        $this->login('anna@example.com', 'falsch');
        $this->login('anna@example.com', 'Kater-Karlo-2026');
        $this->client->getCookieJar()->clear();

        $this->client->loginUser($this->createUser('chef@example.com', 'Chefkatze', admin: true));
        $crawler = $this->client->request('GET', '/admin/benutzer/'.$anna->getId());

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Anna');
        self::assertSelectorTextContains('.admin-facts', 'anna@example.com');

        $stats = $crawler->filter('.admin-stats dd')->each(static fn ($dd): string => $dd->text());
        self::assertSame(['2', '1', '50 %', '29,5', '1'], $stats);

        $games = $crawler->filter('#spiele tbody tr');
        self::assertCount(3, $games);
        self::assertStringContainsString('3 Runden', $crawler->filter('#spiele')->text());
        self::assertStringContainsString('Eine Runde', $crawler->filter('#spiele')->text());
        self::assertStringContainsString('Minka (Bot)', $crawler->filter('#spiele')->text());
        self::assertStringContainsString('läuft', $crawler->filter('#spiele')->text());
        self::assertStringContainsString('🏆', $crawler->filter('#spiele')->text());

        $logins = $crawler->filter('#logins tbody tr');
        self::assertCount(2, $logins);
        self::assertStringContainsString('erfolgreich', $logins->eq(0)->text());
        self::assertStringContainsString('fehlgeschlagen', $logins->eq(1)->text());
        self::assertStringContainsString('127.0.0.0', $logins->eq(0)->text());
    }

    public function testAdminUnlocksTheUploadAndRemovesAnImage(): void
    {
        $anna = $this->createUser('anna@example.com', 'Anna');
        $directory = self::getContainer()->getParameter('app.avatar_dir');
        @mkdir($directory, 0o775, true);
        file_put_contents($directory.'/bild.webp', 'x');
        $anna->setAvatarImage('bild.webp');
        $this->entityManager()->flush();
        $this->client->loginUser($this->createUser('chef@example.com', 'Chefkatze', admin: true));

        $crawler = $this->client->request('GET', '/admin/benutzer/'.$anna->getId());
        self::assertSelectorTextContains('#bild', 'Das Bild ist ausgeblendet');
        $this->client->submit($crawler->selectButton('Upload freischalten')->form());
        self::assertResponseRedirects('/admin/benutzer/'.$anna->getId());
        self::assertTrue($this->reload($anna)->isAvatarUploadAllowed());

        $crawler = $this->client->followRedirect();
        self::assertSelectorTextContains('.notice-success', 'Anna darf jetzt ein eigenes Bild hochladen.');
        self::assertSelectorExists('.admin-user-head img.avatar[src="/uploads/avatars/bild.webp"]');

        $this->client->submit($crawler->selectButton('Bild entfernen')->form());
        self::assertNull($this->reload($anna)->getAvatarImage());
        self::assertFileDoesNotExist($directory.'/bild.webp');

        $crawler = $this->client->followRedirect();
        $this->client->submit($crawler->selectButton('Upload sperren')->form());
        self::assertFalse($this->reload($anna)->isAvatarUploadAllowed());
    }

    public function testDisabledAccountCannotLogInAndItsSessionEnds(): void
    {
        $anna = $this->createUser('anna@example.com', 'Anna');
        $admin = $this->createUser('chef@example.com', 'Chefkatze', admin: true);
        $this->login('anna@example.com', 'Kater-Karlo-2026');
        self::assertResponseRedirects('/');
        $annaCookies = $this->client->getCookieJar()->all();

        $this->client->getCookieJar()->clear();
        $this->client->loginUser($admin);
        $crawler = $this->client->request('GET', '/admin/benutzer/'.$anna->getId());
        $this->client->submit($crawler->selectButton('Konto deaktivieren')->form());
        self::assertTrue($this->reload($anna)->isDisabled());
        $this->client->followRedirect();
        self::assertSelectorTextContains('.notice-success', 'Anna ist deaktiviert');
        self::assertSelectorTextContains('.admin-facts', 'deaktiviert');

        // The open session of Anna ends with the next click.
        $this->useCookies($annaCookies);
        $this->client->request('GET', '/profil');
        self::assertResponseRedirects('/anmelden');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.notice-error', 'Dein Konto ist deaktiviert.');
        $this->client->request('GET', '/profil');
        self::assertResponseRedirects('/anmelden');

        $this->login('anna@example.com', 'Kater-Karlo-2026');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.form-error', 'Dein Konto ist deaktiviert.');
        // A wrong password does not tell that the account exists and is blocked.
        $this->login('anna@example.com', 'falsch');
        $this->client->followRedirect();
        self::assertSelectorTextNotContains('.form-error', 'deaktiviert');

        $this->client->loginUser($admin);
        $crawler = $this->client->request('GET', '/admin/benutzer/'.$anna->getId());
        $this->client->submit($crawler->selectButton('Konto aktivieren')->form());
        self::assertFalse($this->reload($anna)->isDisabled());
        $this->client->getCookieJar()->clear();
        $this->login('anna@example.com', 'Kater-Karlo-2026');
        self::assertResponseRedirects('/');
    }

    public function testDisabledAccountLosesTheRememberMeLogin(): void
    {
        $anna = $this->createUser('anna@example.com', 'Anna');
        $this->login('anna@example.com', 'Kater-Karlo-2026', remember: true);
        $rememberMe = $this->client->getCookieJar()->get('REMEMBERME');
        self::assertNotNull($rememberMe);

        $anna = $this->reload($anna);
        $anna->setDisabled(true);
        $this->entityManager()->flush();
        $this->useCookies([$rememberMe]);
        $this->client->request('GET', '/profil');

        self::assertResponseRedirects('/anmelden');
        self::assertResponseCookieValueSame('REMEMBERME', '');
    }

    public function testAdminGivesAndTakesTheAdminRole(): void
    {
        $anna = $this->createUser('anna@example.com', 'Anna');
        $this->client->loginUser($this->createUser('chef@example.com', 'Chefkatze', admin: true));

        $crawler = $this->client->request('GET', '/admin/benutzer/'.$anna->getId());
        $this->client->submit($crawler->selectButton('Zum Admin machen')->form());
        self::assertTrue($this->reload($anna)->isAdmin());

        $crawler = $this->client->followRedirect();
        self::assertSelectorTextContains('.notice-success', 'Anna ist jetzt Admin.');
        $this->client->submit($crawler->selectButton('Admin-Rolle entziehen')->form());
        self::assertFalse($this->reload($anna)->isAdmin());
    }

    public function testAdminCannotBlockOrDemoteTheOwnAccount(): void
    {
        $admin = $this->createUser('chef@example.com', 'Chefkatze', admin: true);
        $this->client->loginUser($admin);

        $crawler = $this->client->request('GET', '/admin/benutzer/'.$admin->getId());
        self::assertSelectorNotExists('#konto button');
        self::assertSelectorTextContains('#konto', 'Das ist dein Konto.');

        // Hand-made requests change nothing either.
        $token = $crawler->filter('#bild input[name=_token]')->attr('value');
        $this->client->request('POST', '/admin/benutzer/'.$admin->getId().'/sperre', ['_token' => $token]);
        $this->client->request('POST', '/admin/benutzer/'.$admin->getId().'/rolle', ['_token' => $token]);
        $this->client->followRedirect();
        self::assertAnySelectorTextContains('.notice-error', 'Du kannst dein eigenes Konto nicht deaktivieren.');
        self::assertAnySelectorTextContains('.notice-error', 'Du kannst dir die Admin-Rolle nicht selbst entziehen.');
        $admin = $this->reload($admin);
        self::assertFalse($admin->isDisabled());
        self::assertTrue($admin->isAdmin());
    }

    public function testAdminConfirmsAnAddress(): void
    {
        $anna = $this->createUser('anna@example.com', 'Anna', verified: false);
        $this->client->loginUser($this->createUser('chef@example.com', 'Chefkatze', admin: true));

        $crawler = $this->client->request('GET', '/admin');
        self::assertSelectorTextContains('.admin-table', 'unbestätigt');
        $crawler = $this->client->request('GET', '/admin/benutzer/'.$anna->getId());
        $this->client->submit($crawler->selectButton('E-Mail als bestätigt markieren')->form());

        self::assertTrue($this->reload($anna)->isVerified());
        $this->client->followRedirect();
        self::assertSelectorNotExists('button:contains("E-Mail als bestätigt markieren")');
    }

    public function testAdminCreatesAnAccountWithAnInvitation(): void
    {
        $this->createUser('bert@example.com', 'Bert');
        $this->client->loginUser($this->createUser('chef@example.com', 'Chefkatze', admin: true));

        $crawler = $this->client->request('GET', '/admin');
        $crawler = $this->client->click($crawler->selectLink('Neuer Benutzer')->link());
        $this->client->submit($crawler->selectButton('Konto anlegen und einladen')->form([
            'admin_user[email]' => 'BERT@example.com',
            'admin_user[playerName]' => 'bert',
        ]));
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('.account-form', 'Diese E-Mail-Adresse ist schon registriert.');
        self::assertSelectorTextContains('.account-form', 'Dieser Spielername ist schon vergeben.');
        self::assertEmailCount(0);

        $crawler = $this->client->request('GET', '/admin/benutzer/neu');
        $this->client->submit($crawler->selectButton('Konto anlegen und einladen')->form([
            'admin_user[email]' => 'Clara@example.com',
            'admin_user[playerName]' => 'Clara',
            'admin_user[admin]' => true,
        ]));
        $clara = $this->entityManager()->getRepository(User::class)->findOneBy(['email' => 'clara@example.com']);
        self::assertNotNull($clara);
        self::assertResponseRedirects('/admin/benutzer/'.$clara->getId());
        self::assertTrue($clara->isAdmin());
        self::assertFalse($clara->isVerified());

        $email = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $email);
        self::assertEmailAddressContains($email, 'to', 'clara@example.com');
        self::assertEmailSubjectContains($email, 'Dein Konto bei Miaumiau');
        self::assertSame(1, preg_match('#https?://\S+/passwort-neu\?\S+#', (string) $email->getTextBody(), $match));

        // The link is still valid after 6 days and sets the first password.
        $this->client->getCookieJar()->clear();
        self::mockTime('+6 days');
        $crawler = $this->client->request('GET', $match[0]);
        self::assertResponseIsSuccessful();
        $this->client->submit($crawler->selectButton('Passwort speichern')->form([
            'new_password[plainPassword][first]' => 'Mieze-Minka-2027',
            'new_password[plainPassword][second]' => 'Mieze-Minka-2027',
        ]));
        self::assertResponseRedirects('/anmelden');
        self::assertTrue($this->reload($clara)->isVerified());
        $this->login('clara@example.com', 'Mieze-Minka-2027');
        self::assertResponseRedirects('/');
    }

    public function testInvitationExpiresAfterSevenDays(): void
    {
        $this->client->loginUser($this->createUser('chef@example.com', 'Chefkatze', admin: true));
        $crawler = $this->client->request('GET', '/admin/benutzer/neu');
        $this->client->submit($crawler->selectButton('Konto anlegen und einladen')->form([
            'admin_user[email]' => 'clara@example.com',
            'admin_user[playerName]' => 'Clara',
        ]));
        preg_match('#https?://\S+/passwort-neu\?\S+#', (string) self::getMailerMessage()?->getTextBody(), $match);

        self::mockTime('+7 days +1 minute');
        $this->client->request('GET', $match[0]);

        self::assertResponseStatusCodeSame(400);
    }

    public function testActionsNeedACsrfToken(): void
    {
        $anna = $this->createUser('anna@example.com', 'Anna');
        $this->client->loginUser($this->createUser('chef@example.com', 'Chefkatze', admin: true));

        $this->client->request('POST', '/admin/benutzer/'.$anna->getId().'/upload', ['_token' => 'falsch']);

        self::assertResponseStatusCodeSame(403);
        self::assertFalse($this->reload($anna)->isAvatarUploadAllowed());
    }

    /**
     * @param list<\Symfony\Component\BrowserKit\Cookie> $cookies
     */
    private function useCookies(array $cookies): void
    {
        $this->client->getCookieJar()->clear();
        foreach ($cookies as $cookie) {
            $this->client->getCookieJar()->set($cookie);
        }
    }

    private function createGame(User $user, MatchSettings $settings = new MatchSettings()): Game
    {
        [$game] = self::getContainer()->get(GameManager::class)->createGameAgainstBots('', $user, ['Minka'], $settings);

        return $game;
    }

    private function finish(Game $game, bool $annaWins, int $annaPoints): void
    {
        $game = $this->entityManager()->find(Game::class, $game->getId());
        \assert(null !== $game);
        [$human, $bot] = [$game->getSeats()[0]['id'], $game->getSeats()[1]['id']];
        $game->finish([$human => $annaPoints, $bot => 30], [$annaWins ? $human : $bot], new \DateTimeImmutable('2026-12-10 12:30'));
        $this->entityManager()->flush();
    }

    private function login(string $email, string $password, bool $remember = false): void
    {
        $crawler = $this->client->request('GET', '/anmelden');
        $form = $crawler->selectButton('Anmelden')->form(['email' => $email, 'password' => $password]);
        if ($remember) {
            $form['_remember_me']->tick();
        }
        $this->client->submit($form);
        self::mockTime('+1 minute');
    }

    private function createUser(string $email, string $playerName, bool $admin = false, bool $verified = true): User
    {
        $user = new User(new \DateTimeImmutable('2026-12-01'));
        $user->setEmail($email);
        $user->setPlayerName($playerName);
        $user->setPassword(self::getContainer()->get('security.user_password_hasher')->hashPassword($user, 'Kater-Karlo-2026'));
        if ($verified) {
            $user->markVerified();
        }
        $user->setAdmin($admin);
        $this->entityManager()->persist($user);
        $this->entityManager()->flush();

        return $user;
    }

    private function reload(User $user): User
    {
        $this->entityManager()->clear();

        return $this->entityManager()->find(User::class, $user->getId()) ?? throw new \LogicException('The user is gone.');
    }

    private function entityManager(): EntityManagerInterface
    {
        return self::getContainer()->get(EntityManagerInterface::class);
    }
}
