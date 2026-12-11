<?php

namespace App\Tests\Controller;

use App\Entity\Game;
use App\Entity\GameTable;
use App\Game\Card\Card;
use App\Table\TableTopics;
use App\Tests\ResetsDatabase;
use App\Tests\Stub\RecordingHub;
use App\Tests\Stub\StubConnectionProbe;
use PHPUnit\Framework\Attributes\TestDox;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\BrowserKit\CookieJar;
use Symfony\Component\BrowserKit\History;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

/**
 * A game of several humans: every move reaches the other browsers at the table.
 */
final class LiveTableTest extends WebTestCase
{
    use ClockSensitiveTrait;
    use ResetsDatabase;

    private KernelBrowser $anna;
    private KernelBrowser $ben;

    protected function setUp(): void
    {
        $this->anna = self::createClient();
        self::resetDatabase();
        $this->ben = new KernelBrowser($this->anna->getKernel(), [], new History(), new CookieJar());
        StubConnectionProbe::connect(null);
    }

    protected function tearDown(): void
    {
        StubConnectionProbe::connect(null);
        parent::tearDown();
    }

    #[TestDox('ONLINE-03: a player without connection keeps the seat for 60 seconds, then the player is out')]
    public function testAPlayerWithoutConnectionIsOutAfterTheGracePeriod(): void
    {
        self::mockTime();
        $game = $this->startGame(bots: 1);
        [$anna, $ben] = array_column($game->getSeats(), 'id');
        StubConnectionProbe::connect([$anna]);
        RecordingHub::reset();

        $this->checkConnections($this->anna, $game);
        self::assertSame([TableTopics::table($game)], RecordingHub::topics(), 'Anna sees that Ben has no connection.');
        self::use($this->anna)->request('GET', '/spiel/'.$game->getId());
        self::assertSelectorTextContains('.seat-offline', 'Verbindung weg · noch 60 s');

        self::mockTime('+59 seconds');
        $this->checkConnections($this->anna, $game);
        self::assertTrue($this->isActive($game, $ben));

        self::mockTime('+1 second');
        $this->checkConnections($this->anna, $game);
        self::assertFalse($this->isActive($game, $ben));
        self::assertFalse($this->reload($game)->getMatch()->isOver(), 'Anna and the bot play on.');
        self::assertSame([], $this->reload($game)->getAbsences());
        self::use($this->anna)->request('GET', '/spiel/'.$game->getId());
        self::assertSelectorTextContains('.log', 'Ben ist seit 60 Sekunden nicht verbunden und scheidet aus.');
        self::assertSelectorNotExists('.seat-offline');
    }

    #[TestDox('ONLINE-03: a player who comes back within the grace period plays on')]
    public function testAPlayerWhoComesBackPlaysOn(): void
    {
        self::mockTime();
        $game = $this->startGame(bots: 0);
        [$anna, $ben] = array_column($game->getSeats(), 'id');
        StubConnectionProbe::connect([$anna]);
        $this->checkConnections($this->anna, $game);
        self::assertArrayHasKey($ben, $this->reload($game)->getAbsences());

        self::mockTime('+30 seconds');
        StubConnectionProbe::connect([$anna, $ben]);
        $this->checkConnections($this->ben, $game);
        self::assertSame([], $this->reload($game)->getAbsences());

        self::mockTime('+60 seconds');
        StubConnectionProbe::connect([$anna]);
        $this->checkConnections($this->anna, $game);
        self::assertTrue($this->isActive($game, $ben), 'The grace period starts again.');
    }

    public function testAGameAgainstBotsChecksNoConnections(): void
    {
        $crawler = self::use($this->anna)->request('GET', '/');
        $this->anna->submit($crawler->selectButton('Spiel starten')->form(), ['nickname' => 'Anna']);
        $crawler = $this->anna->followRedirect();

        self::assertSame('', $crawler->filter('[data-controller=table]')->attr('data-table-connections-url-value'));
    }

    private function checkConnections(KernelBrowser $browser, Game $game): void
    {
        // The server checks once in a few seconds; the test moves the clock, not the cache.
        self::getContainer()->get('cache.app')->clear();
        $token = $this->formToken($browser, $game);
        self::use($browser)->request('POST', '/spiel/'.$game->getId().'/verbindung', ['_token' => $token]);
        self::assertResponseStatusCodeSame(204);
    }

    private function isActive(Game $game, string $playerId): bool
    {
        return !\in_array($playerId, $this->reload($game)->getMatch()->eliminatedPlayers(), true);
    }

    public function testAMoveIsSentToTheOtherPlayers(): void
    {
        $game = $this->startGame(bots: 0);
        $this->arrange($game, static function ($state, array $ids): void {
            $state->current = $state->indexOf($ids[0]);
            $state->player($ids[0])->hand = Card::listFromCodes('H9', 'S8');
            $state->discardPile = [Card::fromCode('H10')];
        });
        RecordingHub::reset();

        $this->post($this->anna, $game, '/legen', ['play' => 'H9', 'call' => 'none'], ['HTTP_X_TURBO_REQUEST_ID' => 'request-of-anna']);

        self::assertSame(['<turbo-stream action="refresh" request-id="request-of-anna"></turbo-stream>'], RecordingHub::dataFor(TableTopics::table($game)), 'Ben loads the table again. Annas browser ignores the refresh, it follows the redirect.');
        self::use($this->ben)->request('GET', '/spiel/'.$game->getId());
        self::assertSelectorTextContains('.table', 'Du bist dran');
        self::assertSelectorTextContains('.log', 'Anna');
    }

    public function testAnIllegalMoveIsNotSent(): void
    {
        $game = $this->startGame(bots: 0);
        $this->arrange($game, static function ($state, array $ids): void {
            $state->current = $state->indexOf($ids[0]);
            $state->player($ids[0])->hand = Card::listFromCodes('S9', 'S8');
            $state->discardPile = [Card::fromCode('H10')];
        });
        RecordingHub::reset();

        $this->post($this->anna, $game, '/legen', ['play' => 'S9', 'call' => 'none']);

        self::assertSame([], RecordingHub::dataFor(TableTopics::table($game)));
    }

    public function testABotMovesOnceWhenEveryBrowserAsks(): void
    {
        $game = $this->startGame(bots: 2);
        [, , $bot, $nextBot] = $this->arrange($game, static function ($state, array $ids): void {
            $state->current = $state->indexOf($ids[2]);
            $state->player($ids[2])->hand = Card::listFromCodes('H9', 'H8', 'C7');
            $state->player($ids[3])->hand = Card::listFromCodes('H7', 'S8', 'C8');
            $state->discardPile = [Card::fromCode('H10')];
        });

        // Both browsers show the same version and ask for the bot move.
        $annaToken = $this->formToken($this->anna, $game);
        $benToken = $this->formToken($this->ben, $game);
        $version = (string) $this->reload($game)->getVersion();
        self::use($this->anna)->request('POST', '/spiel/'.$game->getId().'/weiter', ['_token' => $annaToken, 'version' => $version]);
        self::use($this->ben)->request('POST', '/spiel/'.$game->getId().'/weiter', ['_token' => $benToken, 'version' => $version]);

        $state = $this->reload($game)->getMatch()->currentRound()?->state();
        self::assertNotNull($state);
        self::assertCount(2, $state->player($bot)->hand);
        self::assertCount(3, $state->player($nextBot)->hand, 'The second request does not move the next bot.');
    }

    public function testAGameAgainstBotsSendsNothing(): void
    {
        $crawler = self::use($this->anna)->request('GET', '/');
        $this->anna->submit($crawler->selectButton('Spiel starten')->form(), ['nickname' => 'Anna']);
        $this->anna->followRedirect();
        RecordingHub::reset();

        $game = $this->reload(self::getContainer()->get(EntityManagerInterface::class)->getRepository(Game::class)->findOneBy([]) ?? throw new \LogicException('No game.'));
        $this->arrange($game, static function ($state, array $ids): void {
            $state->current = $state->indexOf($ids[0]);
            $state->player($ids[0])->hand = Card::listFromCodes('S9', 'S8');
            $state->discardPile = [Card::fromCode('H10')];
        });
        $version = $this->reload($game)->getVersion();

        $this->post($this->anna, $game, '/ziehen', []);

        self::assertGreaterThan($version, $this->reload($game)->getVersion(), 'Anna has drawn.');
        self::assertSame([], RecordingHub::topics());
    }

    /**
     * Anna opens a table, Ben joins, Anna starts.
     */
    private function startGame(int $bots): Game
    {
        $crawler = self::use($this->anna)->request('GET', '/tische');
        $this->anna->submit($crawler->selectButton('Tisch eröffnen')->form(), ['nickname' => 'Anna', 'public' => '0']);
        $crawler = $this->anna->followRedirect();
        $url = (string) $crawler->filter('.invite input')->attr('value');

        self::use($this->ben)->request('GET', $url);
        $this->ben->submitForm('Mitspielen', ['nickname' => 'Ben']);

        self::use($this->anna)->request('GET', $url);
        for ($i = 0; $i < $bots; ++$i) {
            $this->anna->submitForm('Bot dazusetzen');
            $this->anna->followRedirect();
        }
        $this->anna->submitForm('Spiel starten');

        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->clear();
        $table = $em->getRepository(GameTable::class)->findOneBy([]);

        return $table?->getGame() ?? throw new \LogicException('The game did not start.');
    }

    /**
     * @param callable(\App\Game\Round\RoundState, list<string>): void $arrange
     *
     * @return list<string> the seat IDs in seating order
     */
    private function arrange(Game $game, callable $arrange): array
    {
        $game = $this->reload($game);
        $ids = array_column($game->getSeats(), 'id');
        $match = $game->getMatch();
        $state = $match->currentRound()?->state();
        self::assertNotNull($state);
        $state->pendingDraw = 0;
        $state->wish = null;
        $state->startWishPending = false;
        $state->skips = [];
        $arrange($state, $ids);
        $game->storeMatch($match, new \DateTimeImmutable());
        $game->setTurnDeadline(new \DateTimeImmutable('+30 seconds'));
        // A bot on turn may move at once.
        $game->setBotMoveAt(new \DateTimeImmutable());
        self::getContainer()->get(EntityManagerInterface::class)->flush();

        return $ids;
    }

    /**
     * @param array<string, string> $parameters
     * @param array<string, string> $server
     */
    private function post(KernelBrowser $browser, Game $game, string $action, array $parameters, array $server = []): void
    {
        $token = $this->formToken($browser, $game);
        self::use($browser)->request('POST', '/spiel/'.$game->getId().$action, ['_token' => $token, ...$parameters], [], $server);
    }

    private function formToken(KernelBrowser $browser, Game $game): string
    {
        return (string) self::use($browser)->request('GET', '/spiel/'.$game->getId())->filter('input[name=_token]')->attr('value');
    }

    private function reload(Game $game): Game
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->clear();

        return $em->find(Game::class, $game->getId()) ?? throw new \LogicException('The game is gone.');
    }

    private static function use(KernelBrowser $browser): KernelBrowser
    {
        return self::getClient($browser) ?? $browser;
    }
}
