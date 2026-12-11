<?php

namespace App\Tests\Controller;

use App\Entity\Game;
use App\Entity\User;
use App\Table\TableTopics;
use App\Tests\ResetsDatabase;
use App\Tests\Stub\RecordingHub;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

/**
 * The lobby lists the registered players with their online status.
 */
final class PresenceTest extends WebTestCase
{
    use ClockSensitiveTrait;
    use ResetsDatabase;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        self::resetDatabase();
        self::mockTime('2026-12-11 12:00:00');
        RecordingHub::reset();
    }

    public function testTheLobbyListsThePlayersByStatus(): void
    {
        $this->createUser('anna@example.com', 'Anna')->setPresence(new \DateTimeImmutable('2026-12-11 11:59:40'), null);
        $this->createUser('ben@example.com', 'Ben')->setPresence(new \DateTimeImmutable('2026-12-11 11:59:50'), '01a2643c-eaa5-75a1-b46f-8695ef90d26d');
        $this->createUser('carla@example.com', 'Carla')->setPresence(new \DateTimeImmutable('2026-12-11 11:58:00'), null);
        $this->createUser('dora@example.com', 'Dora');
        $this->createUser('emil@example.com', 'Emil', verified: false);
        $this->createUser('finn@example.com', 'Finn')->setShowPresence(false);
        $this->entityManager()->flush();

        $this->client->loginUser($this->entityManager()->getRepository(User::class)->findOneBy(['email' => 'dora@example.com']) ?? throw new \LogicException('No Dora.'));
        $crawler = $this->client->request('GET', '/tische');

        self::assertSame(
            ['Anna (verfügbar)', 'Ben (im Spiel)', 'Carla (offline)', 'Dora (offline) (Du)'],
            $crawler->filter('.player-list li')->each(static fn ($item): string => preg_replace('/\s+/', ' ', trim($item->text()))),
        );
        self::assertSame(['available', 'playing', 'offline', 'offline'], $crawler->filter('.player-list .presence')->each(static fn ($dot): string => substr((string) $dot->attr('class'), \strlen('presence presence-'))));
        self::assertSelectorNotExists('.players a[href="/registrieren"]');
    }

    public function testAGuestSeesOnlyHowManyPlayersAreOnline(): void
    {
        $this->createUser('anna@example.com', 'Anna')->setPresence(new \DateTimeImmutable('2026-12-11 11:59:40'), null);
        $this->createUser('ben@example.com', 'Ben')->setPresence(new \DateTimeImmutable('2026-12-11 11:59:50'), '01a2643c-eaa5-75a1-b46f-8695ef90d26d');
        $this->createUser('carla@example.com', 'Carla');
        $this->createUser('finn@example.com', 'Finn')->setPresence(new \DateTimeImmutable('2026-12-11 11:59:50'), null);
        $this->entityManager()->getRepository(User::class)->findOneBy(['email' => 'finn@example.com'])?->setShowPresence(false);
        $this->entityManager()->flush();

        $crawler = $this->client->request('GET', '/tische');

        self::assertCount(0, $crawler->filter('.player-list'));
        self::assertStringNotContainsString('Anna', $crawler->filter('.players')->text());
        self::assertSelectorTextContains('.players', 'Es sind 2 registrierte Spieler online.');
        self::assertSelectorTextContains('.players', 'Registrier dich, um alle Spieler zu sehen.');
    }

    public function testAGuestSeesThatNobodyIsOnline(): void
    {
        $this->createUser('anna@example.com', 'Anna');

        $this->client->request('GET', '/tische');

        self::assertSelectorTextContains('.players', 'Gerade ist kein registrierter Spieler online.');
    }

    public function testManyOfflinePlayersAreFolded(): void
    {
        foreach (range(1, 9) as $i) {
            $this->createUser("player$i@example.com", "Spieler$i");
        }
        $anna = $this->createUser('anna@example.com', 'Anna');
        $anna->setPresence(new \DateTimeImmutable('2026-12-11 12:00:00'), null);
        $this->entityManager()->flush();
        $this->client->loginUser($anna);

        $this->client->request('GET', '/tische');

        self::assertSelectorTextContains('.players summary', '9 weitere offline');
    }

    public function testASignOfLifeChangesTheStatus(): void
    {
        $anna = $this->createUser('anna@example.com', 'Anna');
        $this->client->loginUser($anna);
        $crawler = $this->client->request('GET', '/tische');
        $token = (string) $crawler->filter('body')->attr('data-presence-token-value');
        self::assertSame('', $crawler->filter('body')->attr('data-presence-game-value'));

        $this->client->request('POST', '/anwesenheit', ['_token' => $token, 'game' => '']);
        self::assertResponseStatusCodeSame(204);
        self::assertSame('available', $this->shownStatus());
        self::assertSame([TableTopics::lobby()], RecordingHub::topics(), 'The lobby shows that Anna is online.');

        // The same status again does not reload the lobby.
        $this->client->request('POST', '/anwesenheit', ['_token' => $token, 'game' => '']);
        self::assertCount(1, RecordingHub::topics());

        // In a running game Anna is playing.
        $crawler = $this->client->request('GET', '/');
        $this->client->submit($crawler->selectButton('Spiel starten')->form());
        $crawler = $this->client->followRedirect();
        $gameId = (string) $crawler->filter('body')->attr('data-presence-game-value');
        self::assertNotSame('', $gameId);
        $this->client->request('POST', '/anwesenheit', ['_token' => $token, 'game' => $gameId]);
        self::assertSame('playing', $this->shownStatus());

        // Without a sign of life for a minute, Anna is offline.
        self::mockTime('+61 seconds');
        self::assertSame('offline', $this->shownStatus());
        self::mockTime('-61 seconds');

        // Closing the page makes Anna offline at once.
        $this->client->request('POST', '/anwesenheit', ['_token' => $token, 'gone' => '1']);
        self::assertSame('offline', $this->shownStatus());
    }

    public function testAPlayerWhoLogsOutIsOfflineAtOnce(): void
    {
        $anna = $this->createUser('anna@example.com', 'Anna');
        $this->client->loginUser($anna);
        $crawler = $this->client->request('GET', '/tische');
        $this->client->request('POST', '/anwesenheit', ['_token' => (string) $crawler->filter('body')->attr('data-presence-token-value'), 'game' => '']);
        self::assertSame('available', $this->shownStatus());
        RecordingHub::reset();

        $crawler = $this->client->request('GET', '/tische');
        $this->client->submit($crawler->selectButton('Abmelden')->form());

        $this->client->request('GET', '/tische');
        self::assertSelectorTextContains('.players', 'Gerade ist kein registrierter Spieler online.');
        self::assertSame([TableTopics::lobby()], RecordingHub::topics(), 'The lobby shows that Anna is offline.');
    }

    public function testAGameOfOthersDoesNotCount(): void
    {
        $anna = $this->createUser('anna@example.com', 'Anna');
        $crawler = $this->client->request('GET', '/');
        $this->client->submit($crawler->selectButton('Spiel starten')->form(), ['nickname' => 'Gast']);
        $gameId = (string) $this->entityManager()->getRepository(Game::class)->findOneBy([])?->getId();

        $this->client->loginUser($anna);
        $token = (string) $this->client->request('GET', '/tische')->filter('body')->attr('data-presence-token-value');
        $this->client->request('POST', '/anwesenheit', ['_token' => $token, 'game' => $gameId]);

        self::assertSame('available', $this->shownStatus());
    }

    public function testAGuestSendsNoSignOfLife(): void
    {
        $crawler = $this->client->request('GET', '/tische');

        self::assertNull($crawler->filter('body')->attr('data-presence-url-value'));
    }

    public function testAPlayerCanLeaveTheList(): void
    {
        $anna = $this->createUser('anna@example.com', 'Anna');
        $this->client->loginUser($anna);

        $crawler = $this->client->request('GET', '/profil');
        self::assertNotNull($crawler->filter('#online-status input[name=showPresence]')->attr('checked'));
        $this->client->submit($crawler->filter('#online-status form')->form(), ['showPresence' => false]);
        $this->client->followRedirect();
        self::assertSelectorTextContains('.notice-success', 'nicht mehr in der Spielerliste');
        self::assertContains(TableTopics::lobby(), RecordingHub::topics());

        $crawler = $this->client->request('GET', '/tische');
        self::assertCount(0, $crawler->filter('.player-list li'));
    }

    private function shownStatus(): string
    {
        $crawler = $this->client->request('GET', '/tische');

        return substr((string) $crawler->filter('.player-list .presence')->attr('class'), \strlen('presence presence-'));
    }

    private function createUser(string $email, string $playerName, bool $verified = true): User
    {
        $user = new User(new \DateTimeImmutable('2026-12-01'));
        $user->setEmail($email);
        $user->setPlayerName($playerName);
        $user->setPassword('not used');
        if ($verified) {
            $user->markVerified();
        }
        $this->entityManager()->persist($user);
        $this->entityManager()->flush();

        return $user;
    }

    private function entityManager(): EntityManagerInterface
    {
        return self::getContainer()->get(EntityManagerInterface::class);
    }
}
