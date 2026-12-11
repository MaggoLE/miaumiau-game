<?php

namespace App\Tests\Controller;

use App\Entity\Game;
use App\Entity\GameTable;
use App\Entity\User;
use App\Table\TableTopics;
use App\Tests\ResetsDatabase;
use App\Tests\Stub\RecordingHub;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\BrowserKit\CookieJar;
use Symfony\Component\BrowserKit\History;

final class TableTest extends WebTestCase
{
    use ResetsDatabase;

    private KernelBrowser $host;

    protected function setUp(): void
    {
        $this->host = self::createClient();
        self::resetDatabase();
        RecordingHub::reset();
    }

    public function testTheHomePageLeadsToTheTables(): void
    {
        $crawler = self::use($this->host)->request('GET', '/');
        $this->host->click($crawler->selectLink('Zu den Tischen')->link());

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Offene Tische');
        self::assertSelectorTextContains('.lobby', 'Gerade wartet kein öffentlicher Tisch');
    }

    public function testTwoGuestsPlayAtOneTable(): void
    {
        $table = $this->openTable('Anna', public: false);
        self::assertSelectorTextContains('h1', 'Tisch von Anna');
        self::assertSelectorExists('.invite input[value$="/tisch/'.$table->getToken().'"]');

        $guest = $this->newBrowser();
        self::use($guest)->request('GET', '/tisch/'.$table->getToken());
        $guest->submitForm('Mitspielen', ['nickname' => 'Ben']);
        $crawler = $guest->followRedirect();
        self::assertSame(['Anna', 'Ben'], $crawler->filter('.seat-list li > span')->each(static fn ($seat): string => explode(' ', trim($seat->text()))[0]));
        self::assertSelectorTextContains('.seat-list li:nth-child(2) .tag-you', 'Du');
        self::assertSelectorNotExists('.host-actions');

        self::use($this->host)->request('GET', '/tisch/'.$table->getToken());
        $this->host->submitForm('Bot dazusetzen');
        $this->host->followRedirect();
        $this->host->submitForm('Spiel starten');
        $this->host->followRedirect();
        self::assertResponseRedirects();
        $this->host->followRedirect();
        self::assertSelectorExists('.table, #table');

        $game = $this->reload($table)->getGame();
        self::assertInstanceOf(Game::class, $game);
        self::assertSame(['Anna', 'Ben', 'Minka'], array_column($game->getSeats(), 'name'));
        self::assertSame(30, $game->getMatch()->settings->turnTimeLimit);

        // The guest is sent from the waiting room to the game, at the own seat.
        self::use($guest)->request('GET', '/tisch/'.$table->getToken());
        self::assertResponseRedirects('/spiel/'.$game->getId());
        $crawler = $guest->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertStringContainsString(rawurlencode(':seat:'.$game->getSeats()[1]['id']), (string) $crawler->filter('turbo-mercure-stream-source')->attr('src'));

        // Everybody at the waiting table got a refresh for each change.
        self::assertCount(4, array_filter(RecordingHub::topics(), static fn (string $topic): bool => $topic === TableTopics::waitingTable($table)));
        self::assertNotContains(TableTopics::lobby(), RecordingHub::topics(), 'A table with an invite link only does not change the lobby.');
    }

    public function testOnlyTheHostRunsTheTable(): void
    {
        $table = $this->openTable('Anna');
        $guest = $this->newBrowser();
        self::use($guest)->request('GET', '/tisch/'.$table->getToken());
        $guest->submitForm('Mitspielen', ['nickname' => 'Ben']);
        $guest->followRedirect();

        $token = $guest->getCrawler()->filter('.leave-form input[name=_token]')->attr('value');
        self::use($guest)->request('POST', '/tisch/'.$table->getToken().'/starten', ['_token' => $token]);
        $guest->followRedirect();
        self::assertSelectorTextContains('.notice-error', 'Das darf nur, wer den Tisch eröffnet hat.');
        self::assertTrue($this->reload($table)->isWaiting());
    }

    public function testTheHostRemovesASeatAndClosesTheTable(): void
    {
        $table = $this->openTable('Anna');
        $guest = $this->newBrowser();
        self::use($guest)->request('GET', '/tisch/'.$table->getToken());
        $guest->submitForm('Mitspielen', ['nickname' => 'Ben']);

        self::use($this->host)->request('GET', '/tisch/'.$table->getToken());
        $this->host->submitForm('Vom Tisch nehmen');
        self::assertSame(['Anna'], array_column($this->reload($table)->getSeats(), 'name'));

        $this->host->followRedirect();
        $this->host->submitForm('Tisch schließen');
        self::assertTrue($this->reload($table)->isClosed());

        self::use($guest)->request('GET', '/tisch/'.$table->getToken());
        self::assertSelectorTextContains('h1', 'Tisch geschlossen');
    }

    public function testTheLobbyListsOnlyPublicWaitingTables(): void
    {
        $public = $this->openTable('Anna', public: true);
        $this->host = $this->newBrowser();
        $this->openTable('Carla', public: false);
        self::assertContains(TableTopics::lobby(), RecordingHub::topics());

        $crawler = $this->newBrowser()->request('GET', '/tische');
        self::assertSame(['Tisch von Anna'], $crawler->filter('.table-list strong')->each(static fn ($name): string => $name->text()));
        self::assertSame('/tisch/'.$public->getToken(), $crawler->filter('.table-list a')->attr('href'));
    }

    public function testAFullTableTakesNoMorePlayers(): void
    {
        $table = $this->openTable('Anna');
        for ($i = 0; $i < 5; ++$i) {
            $this->host->submitForm('Bot dazusetzen');
            $this->host->followRedirect();
        }
        self::assertSelectorNotExists('button:contains("Bot dazusetzen")');

        $guest = $this->newBrowser();
        self::use($guest)->request('GET', '/tisch/'.$table->getToken());
        self::assertSelectorTextContains('.waiting-table', 'Der Tisch ist voll.');
        self::assertSelectorNotExists('.join-form');
    }

    public function testTwoPlayersCannotHaveTheSameName(): void
    {
        $table = $this->openTable('Anna');
        $guest = $this->newBrowser();
        self::use($guest)->request('GET', '/tisch/'.$table->getToken());
        $guest->submitForm('Mitspielen', ['nickname' => 'anna']);
        $guest->followRedirect();

        self::assertSelectorTextContains('.notice-error', 'Am Tisch sitzt schon jemand mit dem Namen „anna“.');
        self::assertCount(1, $this->reload($table)->getSeats());
    }

    public function testONLINE01ATableAllowsAtMost30SecondsPerTurn(): void
    {
        $crawler = self::use($this->host)->request('GET', '/tische');
        self::assertSame(['10', '15', '20', '30'], $crawler->filter('select[name=timeLimit] option')->each(static fn ($option): string => (string) $option->attr('value')));
        self::assertSame('30', $crawler->filter('select[name=timeLimit] option[selected]')->attr('value'));

        self::use($this->host)->request('POST', '/tische', [
            '_token' => $crawler->filter('form.new-game input[name=_token]')->attr('value'),
            'nickname' => 'Anna',
            'timeLimit' => 60,
        ]);
        self::assertResponseStatusCodeSame(422);
    }

    public function testALoggedInPlayerSitsWithTheAccount(): void
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $user = new User(new \DateTimeImmutable('2026-12-01'));
        $user->setEmail('carla@example.com');
        $user->setPlayerName('Carla');
        $user->setPassword('-');
        $user->markVerified();
        $em->persist($user);
        $em->flush();

        $table = $this->openTable('Anna');
        $player = $this->newBrowser();
        $player->loginUser($user);
        self::use($player)->request('GET', '/tisch/'.$table->getToken());
        self::assertSelectorTextContains('.join-form', 'Du spielst als Carla');
        $player->submitForm('Mitspielen');

        self::use($this->host)->request('GET', '/tisch/'.$table->getToken());
        $this->host->submitForm('Spiel starten');
        $game = $this->reload($table)->getGame();
        self::assertInstanceOf(Game::class, $game);
        $gameId = (string) $game->getId();
        $seatId = $game->getSeats()[1]['id'];
        self::assertSame($seatId, $game->seatOfUser($user));

        // On another device without the session, the account finds its seat.
        $device = $this->newBrowser();
        $device->loginUser($user);
        $crawler = self::use($device)->request('GET', '/spiel/'.$gameId);
        self::assertResponseIsSuccessful();
        self::assertStringContainsString(rawurlencode(':seat:'.$seatId), (string) $crawler->filter('turbo-mercure-stream-source')->attr('src'));
    }

    public function testAfterTheMatchAPlayerOpensTheNextTableAndTheOthersJoin(): void
    {
        $table = $this->openTable('Anna');
        $guest = $this->newBrowser();
        self::use($guest)->request('GET', '/tisch/'.$table->getToken());
        $guest->submitForm('Mitspielen', ['nickname' => 'Ben']);
        self::use($this->host)->request('GET', '/tisch/'.$table->getToken());
        $this->host->submitForm('Bot dazusetzen');
        $this->host->followRedirect();
        $this->host->submitForm('Spiel starten');

        // Ben and the bot leave the game, so Anna wins at once (ONLINE-04).
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $game = $this->reload($table)->getGame();
        self::assertInstanceOf(Game::class, $game);
        $gameId = (string) $game->getId();
        $match = $game->getMatch();
        $match->eliminate($game->getSeats()[1]['id']);
        $match->eliminate($game->getSeats()[2]['id']);
        self::assertTrue($match->isOver());
        $game->storeMatch($match, new \DateTimeImmutable());
        $em->flush();

        // Ben finds the button first and opens the next table, with the same settings and bots.
        $crawler = self::use($guest)->request('GET', '/spiel/'.$gameId);
        self::assertSame(['Noch eine Partie', 'Zur Lobby'], $crawler->filter('.play-again .button')->each(static fn ($button): string => trim($button->text())));
        $guest->submitForm('Noch eine Partie');
        self::assertResponseRedirects();
        $guest->followRedirect();
        self::assertSelectorTextContains('h1', 'Tisch von Ben');
        $next = $this->reload($table)->getNext();
        self::assertInstanceOf(GameTable::class, $next);
        self::assertSame(['Ben', 'Minka'], array_column($next->getSeats(), 'name'));
        self::assertSame($table->getSettings(), $next->getSettings());
        self::assertContains(TableTopics::table($game), RecordingHub::topics(), 'The players at the old game table see the new table.');

        // Anna joins the next table from the old game.
        $crawler = self::use($this->host)->request('GET', '/spiel/'.$gameId);
        self::assertSelectorTextContains('.result', 'Ben hat schon einen Tisch für die nächste Partie eröffnet.');
        $this->host->submitForm('Zur neuen Partie');
        $this->host->followRedirect();
        self::assertSelectorTextContains('.seat-list li:nth-child(3)', 'Anna');

        // A second click does not take a second seat.
        self::use($this->host)->request('GET', '/spiel/'.$gameId);
        $this->host->submitForm('Zur neuen Partie');
        self::assertCount(3, $this->reload($next)->getSeats());
    }

    public function testThePlayersSeeWhoLeftAfterTheMatch(): void
    {
        $table = $this->openTable('Anna');
        $ben = $this->newBrowser();
        self::use($ben)->request('GET', '/tisch/'.$table->getToken());
        $ben->submitForm('Mitspielen', ['nickname' => 'Ben']);
        $carla = $this->newBrowser();
        self::use($carla)->request('GET', '/tisch/'.$table->getToken());
        $carla->submitForm('Mitspielen', ['nickname' => 'Carla']);
        self::use($this->host)->request('GET', '/tisch/'.$table->getToken());
        $this->host->submitForm('Spiel starten');

        $em = self::getContainer()->get(EntityManagerInterface::class);
        $game = $this->reload($table)->getGame();
        self::assertInstanceOf(Game::class, $game);
        $gameId = (string) $game->getId();
        $match = $game->getMatch();
        $match->eliminate($game->getSeats()[2]['id']);
        $match->eliminate($game->getSeats()[1]['id']);
        $game->storeMatch($match, new \DateTimeImmutable());
        $em->flush();
        RecordingHub::reset();

        self::use($ben)->request('GET', '/spiel/'.$gameId);
        $ben->submitForm('Zur Lobby', [], 'POST', ['HTTP_X_TURBO_REQUEST_ID' => 'request-of-ben']);
        self::assertResponseRedirects('/tische');
        self::assertSame(['<turbo-stream action="refresh" request-id="request-of-ben"></turbo-stream>'], RecordingHub::dataFor(TableTopics::table($game)));

        self::use($carla)->request('GET', '/spiel/'.$gameId);
        $carla->submitForm('Noch eine Partie');

        $crawler = self::use($this->host)->request('GET', '/spiel/'.$gameId);
        self::assertSame(['Ben hat den Tisch verlassen.', 'Carla ist an den Tisch der neuen Partie gegangen.'], $crawler->filter('.departures li')->each(static fn ($item): string => $item->text()));
        $notices = json_decode((string) $crawler->filter('[data-controller=toasts]')->attr('data-toasts-notices-value'), true);
        self::assertSame(['Ben hat den Tisch verlassen.', 'Carla ist an den Tisch der neuen Partie gegangen.'], array_column($notices, 'text'));

        // Ben does not get a notice about himself, and a second click changes nothing.
        $crawler = self::use($ben)->request('GET', '/spiel/'.$gameId);
        self::assertSame(['Carla ist an den Tisch der neuen Partie gegangen.'], array_column(json_decode((string) $crawler->filter('[data-controller=toasts]')->attr('data-toasts-notices-value'), true), 'text'));
        $ben->submitForm('Zur Lobby');
        self::assertCount(2, $this->reload($table)->getGame()?->getDepartures() ?? []);
    }

    private function openTable(string $nickname, bool $public = false): GameTable
    {
        $crawler = self::use($this->host)->request('GET', '/tische');
        $this->host->submit($crawler->selectButton('Tisch eröffnen')->form(), ['nickname' => $nickname, 'public' => $public ? '1' : '0']);
        self::assertResponseRedirects();
        $this->host->followRedirect();

        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->clear();
        $tables = $em->getRepository(GameTable::class)->findBy([], ['createdAt' => 'DESC']);

        foreach ($tables as $table) {
            if (($table->getSeats()[0]['name'] ?? null) === $nickname) {
                return $table;
            }
        }
        self::fail('The table was not opened.');
    }

    private function reload(GameTable $table): GameTable
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->clear();

        return $em->find(GameTable::class, $table->getId()) ?? throw new \LogicException('The table is gone.');
    }

    /**
     * A second browser with its own session, as a second player.
     */
    private function newBrowser(): KernelBrowser
    {
        return self::use(new KernelBrowser($this->host->getKernel(), [], new History(), new CookieJar()));
    }

    /**
     * Makes the browser the one that the response assertions check.
     */
    private static function use(KernelBrowser $browser): KernelBrowser
    {
        return self::getClient($browser) ?? $browser;
    }
}
