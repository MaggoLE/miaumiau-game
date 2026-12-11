<?php

namespace App\Tests\Controller;

use App\Account\Avatar;
use App\Entity\Game;
use App\Entity\GameParticipant;
use App\Entity\GameTable;
use App\Entity\LoginEvent;
use App\Entity\User;
use App\Table\Request\NewTableRequest;
use App\Table\TableManager;
use App\Tests\ResetsDatabase;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Mime\Email;

final class ProfileTest extends WebTestCase
{
    use ClockSensitiveTrait;
    use ResetsDatabase;

    private const string PASSWORD = 'Kater-Karlo-2026';

    private KernelBrowser $client;
    private string $avatarDir;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        self::resetDatabase();
        self::mockTime('2026-12-10 12:00:00');
        $this->avatarDir = self::getContainer()->getParameter('app.avatar_dir');
        array_map(unlink(...), glob($this->avatarDir.'/*') ?: []);
    }

    public function testProfileNeedsALogin(): void
    {
        $this->client->request('GET', '/profil');

        self::assertResponseRedirects('/anmelden');
    }

    public function testNewAccountHasARandomCat(): void
    {
        $this->client->loginUser($this->createUser('anna@example.com', 'Anna'));

        $this->client->request('GET', '/profil');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('.account-nav svg.avatar-cat');
        self::assertSelectorExists('.avatar-preview svg.avatar-cat');
        self::assertSelectorNotExists('input[name="avatar_image[image]"]');
    }

    public function testBuilderSavesTheCat(): void
    {
        $user = $this->createUser('anna@example.com', 'Anna', new Avatar());
        $this->client->loginUser($user);

        $crawler = $this->client->request('GET', '/profil');
        $this->client->submit($crawler->selectButton('Katze speichern')->form([
            'avatar[fur]' => 'black',
            'avatar[pattern]' => 'mask',
            'avatar[eyes]' => 'blue',
            'avatar[accessory]' => 'crown',
        ]));
        self::assertResponseRedirects('/profil');

        self::assertEquals(new Avatar('black', 'mask', 'blue', 'crown'), $this->reload($user)->getAvatar());
        $this->client->followRedirect();
        self::assertSelectorExists('.account-nav svg.avatar-cat[data-pattern=mask][data-accessory=crown]');
    }

    public function testUploadNeedsThePermissionOfAnAdmin(): void
    {
        $user = $this->createUser('anna@example.com', 'Anna');
        $this->client->loginUser($user);
        $token = $this->client->request('GET', '/profil')->filter('input[name="avatar[_token]"]')->attr('value');

        // A hand-made request with an image changes nothing without the permission.
        $this->client->request('POST', '/profil', ['avatar_image' => ['_token' => $token]], ['avatar_image' => ['image' => $this->image(400, 300)]]);

        self::assertNull($this->reload($user)->getAvatarImage());
        self::assertSame([], glob($this->avatarDir.'/*') ?: []);
    }

    public function testUploadedImageIsCroppedToASquare(): void
    {
        $user = $this->createUser('anna@example.com', 'Anna', uploadAllowed: true);
        $this->client->loginUser($user);

        $this->uploadImage($this->image(400, 300));
        self::assertResponseRedirects('/profil');

        $name = $this->reload($user)->getAvatarImage();
        self::assertNotNull($name);
        self::assertMatchesRegularExpression('/^[0-9a-f]{32}\.webp$/', $name);
        $size = getimagesize($this->avatarDir.'/'.$name);
        self::assertSame([256, 256, 'image/webp'], [$size[0] ?? null, $size[1] ?? null, $size['mime'] ?? null]);

        $this->client->followRedirect();
        self::assertSelectorExists('.account-nav img.avatar[src="/uploads/avatars/'.$name.'"]');
    }

    public function testOtherFilesAreRejected(): void
    {
        $user = $this->createUser('anna@example.com', 'Anna', uploadAllowed: true);
        $this->client->loginUser($user);
        $file = tempnam(sys_get_temp_dir(), 'avatar');
        file_put_contents($file, 'Kein Bild');

        $this->uploadImage(new UploadedFile($file, 'katze.png', 'image/png', test: true));

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('#avatar', 'Bitte lade ein Bild im Format JPG, PNG oder WebP hoch.');
        self::assertNull($this->reload($user)->getAvatarImage());
    }

    public function testBackToTheCatDeletesTheImage(): void
    {
        $user = $this->createUser('anna@example.com', 'Anna', uploadAllowed: true);
        $this->client->loginUser($user);
        $this->uploadImage($this->image(300, 300));
        $name = (string) $this->reload($user)->getAvatarImage();
        self::assertFileExists($this->avatarDir.'/'.$name);

        $crawler = $this->client->request('GET', '/profil');
        $this->client->submit($crawler->selectButton('Bild löschen und Katze verwenden')->form());

        self::assertNull($this->reload($user)->getAvatarImage());
        self::assertFileDoesNotExist($this->avatarDir.'/'.$name);
    }

    public function testImageIsHiddenWhenThePermissionEnds(): void
    {
        $user = $this->createUser('anna@example.com', 'Anna', uploadAllowed: true);
        $this->client->loginUser($user);
        $this->uploadImage($this->image(300, 300));

        $user = $this->reload($user);
        $user->setAvatarUploadAllowed(false);
        $this->entityManager()->flush();

        $this->client->request('GET', '/profil');
        self::assertSelectorExists('.account-nav svg.avatar-cat');
        self::assertSelectorNotExists('img.avatar');
    }

    public function testAvatarsAtTheTable(): void
    {
        $user = $this->createUser('anna@example.com', 'Anna', new Avatar('grey', 'tabby', 'yellow', 'hat'));
        $this->client->loginUser($user);
        $game = $this->createGame();

        $this->client->request('GET', '/spiel/'.$game->getId());

        self::assertSelectorExists('.me svg.avatar-cat[data-pattern=tabby][data-accessory=hat]');
        self::assertSelectorExists('.opponents svg.avatar-cat');
        self::assertSelectorTextContains('.opponents', '🤖');
    }

    public function testNewPlayerNameShowsInRunningGames(): void
    {
        $user = $this->createUser('anna@example.com', 'Anna');
        $this->createUser('bert@example.com', 'Bert');
        $this->client->loginUser($user);
        $game = $this->createGame();

        $this->changeName('Gelöschter Spieler');
        self::assertResponseStatusCodeSame(422);

        $this->changeName('bERT');
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('#name', 'Dieser Spielername ist schon vergeben.');

        $this->changeName('ANNA');
        self::assertResponseRedirects('/profil');
        $this->changeName('Annabell');
        self::assertResponseRedirects('/profil');

        self::assertSame('Annabell', $this->reload($user)->getPlayerName());
        $game = $this->entityManager()->find(Game::class, $game->getId());
        self::assertSame('Annabell', $game?->getSeats()[0]['name']);
    }

    public function testEmailChangeNeedsTheConfirmationOfTheNewAddress(): void
    {
        $user = $this->createUser('anna@example.com', 'Anna');
        $this->createUser('bert@example.com', 'Bert');
        $this->client->loginUser($user);

        $this->changeEmail('neu@example.com', 'falsch');
        self::assertSelectorTextContains('#email', 'Das Passwort ist falsch.');
        $this->changeEmail('Bert@example.com', self::PASSWORD);
        self::assertSelectorTextContains('#email', 'Diese E-Mail-Adresse ist schon registriert.');
        self::assertEmailCount(0);

        $this->changeEmail('Neu@Example.com', self::PASSWORD);
        self::assertResponseRedirects('/profil');
        $user = $this->reload($user);
        self::assertSame('anna@example.com', $user->getEmail());
        self::assertSame('neu@example.com', $user->getPendingEmail());

        $email = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $email);
        self::assertEmailAddressContains($email, 'to', 'neu@example.com');
        self::assertSame(1, preg_match('#https?://\S+/konto/email-bestaetigen\?\S+#', (string) $email->getTextBody(), $match));

        // Opened in the browser of the session: the player stays logged in.
        $this->client->request('GET', $match[0]);
        self::assertResponseRedirects('/profil');
        $this->client->followRedirect();
        self::assertAnySelectorTextContains('.notice-success', 'Deine E-Mail-Adresse ist jetzt neu@example.com.');
        self::assertSelectorTextContains('.profile', 'neu@example.com');
        $user = $this->reload($user);
        self::assertSame('neu@example.com', $user->getEmail());
        self::assertNull($user->getPendingEmail());

        $this->client->request('GET', $match[0]);
        self::assertResponseStatusCodeSame(400);

        $crawler = $this->client->request('GET', '/');
        $this->client->submit($crawler->selectButton('Abmelden')->form());
        $this->login('anna@example.com', self::PASSWORD);
        self::assertResponseRedirects('/anmelden');
        $this->login('neu@example.com', self::PASSWORD);
        self::assertResponseRedirects('/');
    }

    public function testEmailChangeConfirmedInAnotherBrowserAsksForANewLogin(): void
    {
        $user = $this->createUser('anna@example.com', 'Anna');
        $this->client->loginUser($user);
        $this->changeEmail('neu@example.com', self::PASSWORD);
        preg_match('#https?://\S+/konto/email-bestaetigen\?\S+#', (string) self::getMailerMessage()?->getTextBody(), $match);

        // The first browser keeps a session with the old address. It ends with the next request.
        $cookies = $this->client->getCookieJar()->all();
        $this->client->getCookieJar()->clear();
        $this->client->request('GET', $match[0]);
        self::assertResponseRedirects('/anmelden');
        $this->client->followRedirect();
        self::assertAnySelectorTextContains('.notice-success', 'Melde dich bitte mit der neuen Adresse an.');

        foreach ($cookies as $cookie) {
            $this->client->getCookieJar()->set($cookie);
        }
        $this->client->request('GET', '/profil');
        self::assertResponseRedirects('/anmelden');
    }

    public function testEmailChangeSendsAtMostThreeMailsPerHourToAnAddress(): void
    {
        $this->client->loginUser($this->createUser('anna@example.com', 'Anna'));

        for ($i = 0; $i < 4; ++$i) {
            $this->changeEmail('opfer@example.com', self::PASSWORD);
        }

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('#email', 'An diese Adresse sind schon mehrere Mails unterwegs.');
        self::assertCount(3, self::getMailerMessages());
    }

    public function testSmallProfileFormsNeedACsrfToken(): void
    {
        $user = $this->createUser('anna@example.com', 'Anna', uploadAllowed: true);
        $user->setAvatarImage('bild.webp');
        $user->setPendingEmail('neu@example.com');
        $this->entityManager()->flush();
        $this->client->loginUser($user);

        $this->client->request('POST', '/profil/baukasten', ['_token' => 'falsch']);
        self::assertResponseStatusCodeSame(403);
        $this->client->request('POST', '/profil/email-abbrechen');
        self::assertResponseStatusCodeSame(403);

        $user = $this->reload($user);
        self::assertSame('bild.webp', $user->getAvatarImage());
        self::assertSame('neu@example.com', $user->getPendingEmail());
    }

    public function testCancelledEmailChangeMakesTheLinkUseless(): void
    {
        $user = $this->createUser('anna@example.com', 'Anna');
        $this->client->loginUser($user);
        $this->changeEmail('neu@example.com', self::PASSWORD);
        preg_match('#https?://\S+/konto/email-bestaetigen\?\S+#', (string) self::getMailerMessage()?->getTextBody(), $match);

        $crawler = $this->client->request('GET', '/profil');
        $this->client->submit($crawler->selectButton('Änderung abbrechen')->form());
        $this->client->request('GET', $match[0]);

        self::assertResponseStatusCodeSame(400);
        self::assertSame('anna@example.com', $this->reload($user)->getEmail());
    }

    public function testPasswordChangeKeepsThePlayerLoggedIn(): void
    {
        $user = $this->createUser('anna@example.com', 'Anna');
        $this->login('anna@example.com', self::PASSWORD);

        $this->changePassword('falsch', 'Mieze-Minka-2027');
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('#passwort', 'Das Passwort ist falsch.');

        $this->changePassword(self::PASSWORD, 'Mieze-Minka-2027');
        self::assertResponseRedirects('/profil');
        $this->client->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.notice-success', 'Dein neues Passwort ist gespeichert.');

        $crawler = $this->client->request('GET', '/');
        $this->client->submit($crawler->selectButton('Abmelden')->form());
        $this->login('anna@example.com', self::PASSWORD);
        self::assertResponseRedirects('/anmelden');
        $this->login('anna@example.com', 'Mieze-Minka-2027');
        self::assertResponseRedirects('/');
    }

    public function testDeleteNeedsThePasswordAndTheConfirmation(): void
    {
        $user = $this->createUser('anna@example.com', 'Anna');
        $this->client->loginUser($user);

        $this->deleteAccount('falsch', true);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('.account-form', 'Das Passwort ist falsch.');

        $this->deleteAccount(self::PASSWORD, false);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('.account-form', 'Bitte bestätige, dass du dein Konto löschen möchtest.');

        self::assertNotNull($this->entityManager()->find(User::class, $user->getId()));
    }

    public function testDeletedAccountLeavesNoNameInTheGameLog(): void
    {
        $this->createUser('anna@example.com', 'Anna');
        $this->login('anna@example.com', self::PASSWORD);
        $game = $this->createGame();
        $game->logAction('Anna legt Pik König.', new \DateTimeImmutable());
        $game->logAction('Annabell zieht eine Karte. Anna sagt „Miau“.', new \DateTimeImmutable());
        $this->entityManager()->flush();

        $this->deleteAccount(self::PASSWORD, true);

        $this->entityManager()->clear();
        $game = $this->entityManager()->find(Game::class, $game->getId());
        $texts = array_column($game->getLog(), 'text');
        self::assertContains('Gelöschter Spieler legt Pik König.', $texts);
        self::assertContains('Annabell zieht eine Karte. Gelöschter Spieler sagt „Miau“.', $texts);
        foreach ($texts as $text) {
            self::assertDoesNotMatchRegularExpression('/\\bAnna\\b/u', $text);
        }
    }

    public function testDeletedAccountLeavesItsWaitingRooms(): void
    {
        $anna = $this->createUser('anna@example.com', 'Anna');
        $ben = $this->createUser('ben@example.com', 'Ben');
        $tables = self::getContainer()->get(TableManager::class);
        [$bensTable] = $tables->open(new NewTableRequest(), $ben);
        $tables->join($bensTable, '', $anna);
        [$annasTable] = $tables->open(new NewTableRequest(), $anna);
        $this->login('anna@example.com', self::PASSWORD);

        $this->deleteAccount(self::PASSWORD, true);

        $this->entityManager()->clear();
        $bensTable = $this->entityManager()->find(GameTable::class, $bensTable->getId());
        self::assertSame(['Ben'], array_column($bensTable->getSeats(), 'name'));
        self::assertTrue($bensTable->isWaiting());
        self::assertTrue($this->entityManager()->find(GameTable::class, $annasTable->getId())->isClosed());
    }

    public function testDeletedAccountKeepsItsGames(): void
    {
        $user = $this->createUser('anna@example.com', 'Anna', uploadAllowed: true);
        $this->login('anna@example.com', self::PASSWORD);
        $game = $this->createGame();
        $this->uploadImage($this->image(300, 300));
        $image = (string) $this->reload($user)->getAvatarImage();
        $userId = $user->getId();

        $this->deleteAccount(self::PASSWORD, true);

        self::assertResponseRedirects();
        self::assertNull($this->entityManager()->find(User::class, $userId));
        self::assertSame([], $this->entityManager()->getRepository(LoginEvent::class)->findAll());
        self::assertFileDoesNotExist($this->avatarDir.'/'.$image);

        $game = $this->entityManager()->find(Game::class, $game->getId());
        self::assertNotNull($game);
        $seat = $game->getSeats()[0];
        self::assertSame(User::DELETED_PLAYER_NAME, $seat['name']);
        self::assertNull($seat['userId']);
        self::assertFalse($game->isGuest($seat['id']));
        $participant = $this->entityManager()->getRepository(GameParticipant::class)->findOneBy(['game' => $game, 'bot' => false]);
        self::assertSame(User::DELETED_PLAYER_NAME, $participant?->getName());
        self::assertNull($participant->getUser());

        // The session and the "Angemeldet bleiben" cookie are gone.
        self::assertResponseCookieValueSame('REMEMBERME', '');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.notice-success', 'Dein Konto ist gelöscht.');
        self::assertSelectorExists('a[href="/anmelden"]');
        $this->login('anna@example.com', self::PASSWORD);
        self::assertResponseRedirects('/anmelden');
    }

    private function deleteAccount(string $password, bool $confirm): void
    {
        $crawler = $this->client->request('GET', '/profil/loeschen');
        $form = $crawler->selectButton('Konto endgültig löschen')->form(['delete_account[currentPassword]' => $password]);
        if ($confirm) {
            $form['delete_account[confirm]']->tick();
        }
        $this->client->submit($form);
    }

    private function uploadImage(UploadedFile $file): void
    {
        $crawler = $this->client->request('GET', '/profil');
        $form = $crawler->selectButton('Bild hochladen')->form();
        $form['avatar_image[image]']->upload($file->getPathname());
        $this->client->submit($form);
    }

    private function image(int $width, int $height): UploadedFile
    {
        $image = imagecreatetruecolor($width, $height);
        imagefill($image, 0, 0, (int) imagecolorallocate($image, 200, 120, 40));
        $file = tempnam(sys_get_temp_dir(), 'avatar').'.png';
        imagepng($image, $file);

        return new UploadedFile($file, 'katze.png', 'image/png', test: true);
    }

    private function changeName(string $name): void
    {
        $crawler = $this->client->request('GET', '/profil');
        $this->client->submit($crawler->selectButton('Namen speichern')->form(['player_name[playerName]' => $name]));
    }

    private function changeEmail(string $email, string $password): void
    {
        $crawler = $this->client->request('GET', '/profil');
        $this->client->submit($crawler->selectButton('Adresse ändern')->form([
            'email_change[email]' => $email,
            'email_change[currentPassword]' => $password,
        ]));
    }

    private function changePassword(string $current, string $new): void
    {
        $crawler = $this->client->request('GET', '/profil');
        $this->client->submit($crawler->selectButton('Passwort ändern')->form([
            'password_change[currentPassword]' => $current,
            'password_change[plainPassword][first]' => $new,
            'password_change[plainPassword][second]' => $new,
        ]));
    }

    private function login(string $email, string $password): void
    {
        $crawler = $this->client->request('GET', '/anmelden');
        $this->client->submit($crawler->selectButton('Anmelden')->form(['email' => $email, 'password' => $password]));
    }

    private function createGame(): Game
    {
        $crawler = $this->client->request('GET', '/');
        $this->client->submit($crawler->selectButton('Spiel starten')->form(['bots' => '1']));
        $games = $this->entityManager()->getRepository(Game::class)->findAll();
        self::assertCount(1, $games);

        return $games[0];
    }

    private function createUser(string $email, string $playerName, ?Avatar $avatar = null, bool $uploadAllowed = false): User
    {
        $user = new User(new \DateTimeImmutable('2026-12-01'), $avatar);
        $user->setEmail($email);
        $user->setPlayerName($playerName);
        $user->setPassword(self::getContainer()->get('security.user_password_hasher')->hashPassword($user, self::PASSWORD));
        $user->markVerified();
        $user->setAvatarUploadAllowed($uploadAllowed);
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
