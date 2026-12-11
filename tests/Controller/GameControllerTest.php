<?php

namespace App\Tests\Controller;

use App\Entity\Game;
use App\Entity\GameParticipant;
use App\Entity\User;
use App\Game\Card\Card;
use App\Game\Card\Suit;
use App\Game\Round\RoundState;
use App\Tests\ResetsDatabase;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

final class GameControllerTest extends WebTestCase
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

    public function testHomeShowsTheForm(): void
    {
        $this->client->request('GET', '/');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Neues Spiel gegen Bots');
        self::assertSelectorExists('form input[name=nickname]');
    }

    public function testFormDefaults(): void
    {
        $crawler = $this->client->request('GET', '/');

        self::assertSame('2', $crawler->filter('select[name=bots] option[selected]')->attr('value'));
        self::assertSame('0', $crawler->filter('select[name=timeLimit] option[selected]')->attr('value'));
        self::assertCount(5, $crawler->filter('input[name="botNames[]"]'));
        self::assertSame('Minka', $crawler->filter('input[name="botNames[]"]')->first()->attr('value'));
    }

    public function testBotNamesCanBeChosen(): void
    {
        $game = $this->createGame(bots: 3, botNames: ['Garfield', '', 'Tom', 'Unused']);

        self::assertSame(['Anna', 'Garfield', 'Felix', 'Tom'], array_column($game->getSeats(), 'name'));

        // The form remembers the names for the next game.
        $crawler = $this->client->request('GET', '/');
        self::assertSame('Garfield', $crawler->filter('input[name="botNames[]"]')->first()->attr('value'));
        self::assertSame('3', $crawler->filter('select[name=bots] option[selected]')->attr('value'));
    }

    public function testCreateGame(): void
    {
        $game = $this->createGame(bots: 2);

        $this->client->request('GET', '/spiel/'.$game->getId());

        self::assertResponseIsSuccessful();
        self::assertSelectorCount(2, '.opponents .seat');
        self::assertSelectorTextContains('.opponents', 'Minka');
        self::assertSelectorTextContains('.me .seat-name', 'Anna');
        self::assertGreaterThanOrEqual(7, $this->client->getCrawler()->filter('.me .hand-card')->count());
    }

    public function testOtherSessionsCannotSeeTheGame(): void
    {
        $game = $this->createGame();
        $this->client->getCookieJar()->clear();

        $this->client->request('GET', '/spiel/'.$game->getId());

        self::assertResponseStatusCodeSame(403);
    }

    public function testPlayACard(): void
    {
        $game = $this->createGame();
        $me = $this->arrange($game, static function (RoundState $state, string $me): void {
            $state->player($me)->hand = Card::listFromCodes('H9', 'C7', 'DK');
            $state->discardPile = [Card::fromCode('H10')];
        });

        $this->client->request('GET', '/spiel/'.$game->getId());
        self::assertSelectorTextContains('.calls', '„Miau“');
        self::assertSelectorTextContains('.calls', '„Miau Miau“');

        $this->post('/spiel/'.$game->getId().'/legen', ['play' => 'H9', 'call' => 'none']);
        self::assertResponseRedirects('/spiel/'.$game->getId());
        $this->client->followRedirect();

        self::assertSame(['C7', 'DK'], $this->hand($game, $me));
        self::assertSelectorTextContains('.log', 'Anna legt Herz 9.');
    }

    public function testPlayAJackWithWish(): void
    {
        $game = $this->createGame();
        $this->arrange($game, static function (RoundState $state, string $me): void {
            $state->player($me)->hand = Card::listFromCodes('CJ', 'C7', 'DK');
            $state->discardPile = [Card::fromCode('H10')];
        });

        $this->post('/spiel/'.$game->getId().'/legen', ['play' => 'CJ|H', 'call' => 'none']);
        $this->client->followRedirect();

        self::assertSame(Suit::Hearts, $this->reload($game)->getMatch()->currentRound()?->state()->wish);
        self::assertSelectorTextContains('.status', 'Wunsch: ♥ Herz');
    }

    public function testIllegalMoveShowsAMessage(): void
    {
        $game = $this->createGame();
        $me = $this->arrange($game, static function (RoundState $state, string $me): void {
            $state->player($me)->hand = Card::listFromCodes('S9', 'C7');
            $state->discardPile = [Card::fromCode('H10')];
        });

        $this->post('/spiel/'.$game->getId().'/legen', ['play' => 'S9', 'call' => 'none']);
        $this->client->followRedirect();

        self::assertSelectorTextContains('.flash', 'Regel PLAY-01');
        self::assertSame(['S9', 'C7'], $this->hand($game, $me));
    }

    public function testDrawACard(): void
    {
        $game = $this->createGame();
        $me = $this->arrange($game, static function (RoundState $state, string $me): void {
            $state->player($me)->hand = Card::listFromCodes('S9');
            $state->discardPile = [Card::fromCode('H10')];
        });

        $this->post('/spiel/'.$game->getId().'/ziehen');

        self::assertCount(2, $this->hand($game, $me));
    }

    public function testBotMovesWhenAdvancing(): void
    {
        $game = $this->createGame(bots: 1);
        $this->arrange($game, static function (RoundState $state): void {
            $state->current = $state->indexOf('bot-1');
            $state->player('bot-1')->hand = Card::listFromCodes('H9', 'S8');
            $state->discardPile = [Card::fromCode('H10')];
        });

        $this->post('/spiel/'.$game->getId().'/weiter');

        self::assertSame(['S8'], $this->hand($game, 'bot-1'));
    }

    public function testAMiauCallOfABotIsAnnounced(): void
    {
        $game = $this->createGame(bots: 1);
        $this->arrange($game, static function (RoundState $state): void {
            $state->current = $state->indexOf('bot-1');
            $state->player('bot-1')->hand = Card::listFromCodes('H9', 'S8');
            $state->discardPile = [Card::fromCode('H10')];
        });

        $this->post('/spiel/'.$game->getId().'/weiter');
        $crawler = $this->client->request('GET', '/spiel/'.$game->getId());

        $calls = json_decode((string) $crawler->filter('[data-controller=toasts]')->attr('data-toasts-notices-value'), true);
        self::assertCount(1, $calls);
        self::assertSame('Minka sagt „Miau“!', $calls[0]['text']);
        self::assertSelectorExists('#toasts');
    }

    public function testTheOwnMiauCallIsNotAnnounced(): void
    {
        $game = $this->createGame(bots: 1);
        $this->arrange($game, static function (RoundState $state, string $me): void {
            $state->player($me)->hand = Card::listFromCodes('H9', 'S8');
            $state->discardPile = [Card::fromCode('H10')];
        });

        $this->post('/spiel/'.$game->getId().'/legen', ['play' => 'H9', 'call' => 'mau']);
        $crawler = $this->client->request('GET', '/spiel/'.$game->getId());

        self::assertStringContainsString('„Miau!“', $crawler->filter('.log, .history, body')->last()->text());
        self::assertSame('[]', $crawler->filter('[data-controller=toasts]')->attr('data-toasts-notices-value'));
    }

    public function testOnlyARightMiauCallIsMarkedForTheNotice(): void
    {
        $game = $this->createGame(bots: 1);
        $me = $this->arrange($game, static function (RoundState $state, string $me): void {
            $state->player($me)->hand = Card::listFromCodes('H9', 'S8', 'C7');
            $state->discardPile = [Card::fromCode('H10')];
        });

        // CALL-03: "Miau" with two cards left is a false call.
        $this->post('/spiel/'.$game->getId().'/legen', ['play' => 'H9', 'call' => 'mau']);

        $calls = array_filter($this->reload($game)->getLog(), static fn (array $entry): bool => str_contains($entry['text'], '„Miau!“'));
        self::assertCount(1, $calls);
        self::assertArrayNotHasKey('miau', array_values($calls)[0]);
        self::assertCount(5, $this->hand($game, $me), 'The false call costs 3 cards.');
    }

    public function testARightMiauCallIsMarkedForTheNotice(): void
    {
        $game = $this->createGame(bots: 1);
        $me = $this->arrange($game, static function (RoundState $state, string $me): void {
            $state->player($me)->hand = Card::listFromCodes('H9', 'S8');
            $state->discardPile = [Card::fromCode('H10')];
        });

        $this->post('/spiel/'.$game->getId().'/legen', ['play' => 'H9', 'call' => 'mau']);

        $calls = array_values(array_filter($this->reload($game)->getLog(), static fn (array $entry): bool => isset($entry['miau'])));
        self::assertCount(1, $calls);
        self::assertSame($me, $calls[0]['miau']['player']);
    }

    public function testPlayAgainAgainstTheSameBots(): void
    {
        $game = $this->createGame(bots: 2, timeLimit: 0, botNames: ['Felix', 'Luna']);
        $this->arrange($game, static function (RoundState $state, string $me): void {
            $state->player($me)->hand = Card::listFromCodes('H9');
            $state->discardPile = [Card::fromCode('H10')];
        });
        $this->post('/spiel/'.$game->getId().'/legen', ['play' => 'H9', 'call' => 'maumau']);
        $crawler = $this->client->request('GET', '/spiel/'.$game->getId());
        self::assertSelectorTextContains('.winner', 'Partie gewonnen von Anna');
        self::assertSame(['Noch eine Partie', 'Andere Einstellungen', 'Zur Lobby'], $crawler->filter('.play-again .button')->each(static fn ($button): string => trim($button->text())));

        $this->post('/spiel/'.$game->getId().'/nochmal');
        self::assertResponseRedirects();
        $next = $this->client->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('.winner');

        $games = $this->entityManager()->getRepository(Game::class)->findBy([], ['createdAt' => 'ASC']);
        self::assertCount(2, $games);
        self::assertSame(['Anna', 'Felix', 'Luna'], array_column($games[1]->getSeats(), 'name'));
        self::assertNull($games[1]->getMatch()->settings->turnTimeLimit);
        self::assertStringContainsString((string) $games[1]->getId(), $next->getUri());
    }

    public function testPlayAgainNeedsAFinishedMatch(): void
    {
        $game = $this->createGame();

        $this->post('/spiel/'.$game->getId().'/nochmal');

        self::assertResponseRedirects('/spiel/'.$game->getId());
        self::assertCount(1, $this->entityManager()->getRepository(Game::class)->findAll());
    }

    public function testABotMovesNotBeforeItsTime(): void
    {
        $game = $this->createGame(bots: 1);
        $this->arrange($game, static function (RoundState $state): void {
            $state->current = $state->indexOf('bot-1');
            $state->player('bot-1')->hand = Card::listFromCodes('H9', 'S8');
            $state->discardPile = [Card::fromCode('H10')];
        });
        $stored = $this->reload($game);
        $stored->setBotMoveAt(new \DateTimeImmutable('2026-12-10 12:00:04'));
        $this->entityManager()->flush();

        // Every browser asks at the time of the server. A request that is too early does nothing.
        $this->post('/spiel/'.$game->getId().'/weiter');
        self::assertCount(2, $this->hand($game, 'bot-1'));

        // Half a second early is fine: the clocks of browser and server differ a little.
        self::mockTime('2026-12-10 12:00:03.6');
        $this->post('/spiel/'.$game->getId().'/weiter');
        self::assertSame(['S8'], $this->hand($game, 'bot-1'));
    }

    public function testTheServerSetsTheTimeOfTheBotMove(): void
    {
        $game = $this->createGame(bots: 1);
        $me = $this->arrange($game, static function (RoundState $state, string $me): void {
            $state->player($me)->hand = Card::listFromCodes('H9', 'S8', 'C7');
            $state->discardPile = [Card::fromCode('H10')];
        });

        $this->post('/spiel/'.$game->getId().'/legen', ['play' => 'H9', 'call' => 'none']);
        $crawler = $this->client->request('GET', '/spiel/'.$game->getId());

        $botMoveAt = $this->reload($game)->getBotMoveAt();
        self::assertNotNull($botMoveAt);
        $delay = $botMoveAt->getTimestamp() - new \DateTimeImmutable('2026-12-10 12:00:00')->getTimestamp();
        self::assertGreaterThanOrEqual(3, $delay);
        self::assertLessThanOrEqual(5, $delay);
        self::assertNull($this->reload($game)->getTurnDeadline(), 'A bot has no deadline.');

        $table = $crawler->filter('[data-controller=table]');
        self::assertSame($botMoveAt->format('Uv'), $table->attr('data-table-bot-move-at-value'));
        self::assertSame(new \DateTimeImmutable('2026-12-10 12:00:00')->format('Uv'), $table->attr('data-table-server-now-value'));
        self::assertSame(['S8', 'C7'], $this->hand($game, $me));
    }

    public function testTimeIsUp(): void
    {
        $game = $this->createGame();
        $me = $this->arrange($game, static function (RoundState $state, string $me): void {
            $state->player($me)->hand = Card::listFromCodes('H9');
            $state->discardPile = [Card::fromCode('H10')];
        });

        // A request before the deadline does nothing.
        $this->post('/spiel/'.$game->getId().'/weiter');
        self::assertCount(1, $this->hand($game, $me));

        self::mockTime('+11 seconds');
        $this->post('/spiel/'.$game->getId().'/weiter');
        self::assertCount(2, $this->hand($game, $me));
    }

    public function testLogIsNumberedPerRoundWithElapsedTime(): void
    {
        $game = $this->createGame(timeLimit: 0);
        $actionsBefore = $this->reload($game)->getRoundActions();
        $this->arrange($game, static function (RoundState $state, string $me): void {
            $state->player($me)->hand = Card::listFromCodes('HQ', 'C7', 'DK');
            $state->discardPile = [Card::fromCode('H10')];
        });

        self::mockTime('+75 seconds');
        $this->post('/spiel/'.$game->getId().'/legen', ['play' => 'HQ', 'call' => 'none']);
        $crawler = $this->client->followRedirect();

        $newest = $crawler->filter('.log li')->first();
        self::assertSame((string) ($actionsBefore + 1), $newest->filter('.log-number')->text());
        self::assertSame('Anna legt Herz Dame.', $newest->filter('.log-text')->text());
        self::assertSame('1:15', $newest->filter('.log-time')->text());

        // The list counts down from the newest entry.
        $numbers = $crawler->filter('.log .log-number')->each(static fn ($node): int => (int) $node->text());
        self::assertSame(range($actionsBefore + 1, 1), $numbers);

        self::assertSelectorTextContains('.status', '1:15 · '.($actionsBefore + 1).' Aktionen');
    }

    public function testRoundCountModeShowsTheRoundOfTheMatch(): void
    {
        $crawler = $this->client->request('GET', '/');
        self::assertCount(1, $crawler->filter('input[name="mode"][value="round_count"]'));
        self::assertSelectorExists('input[name="roundCount"][value="5"][max="50"]');

        $game = $this->createGame(mode: 'round_count', roundCount: 3);
        $this->client->request('GET', '/spiel/'.$game->getId());

        self::assertSelectorTextContains('.status', 'Runde 1 von 3');
        self::assertSelectorTextContains('.me', '0 Strafpunkte');
    }

    public function testMoveWithoutCsrfTokenIsRejected(): void
    {
        $game = $this->createGame(timeLimit: 0);
        $me = $this->arrange($game, static function (RoundState $state, string $me): void {
            $state->player($me)->hand = Card::listFromCodes('HQ', 'C7', 'DK');
            $state->discardPile = [Card::fromCode('H10')];
        });

        $this->client->request('POST', '/spiel/'.$game->getId().'/legen', ['play' => 'HQ', 'call' => 'none']);
        self::assertResponseStatusCodeSame(403);

        $this->client->request('POST', '/spiel/'.$game->getId().'/legen', ['play' => 'HQ', 'call' => 'none', '_token' => 'wrong']);
        self::assertResponseStatusCodeSame(403);

        self::assertSame(['HQ', 'C7', 'DK'], $this->hand($game, $me));
    }

    public function testNewGameWithoutCsrfTokenIsRejected(): void
    {
        $this->client->request('POST', '/spiel', ['nickname' => 'Anna']);

        self::assertResponseStatusCodeSame(403);
        self::assertCount(0, $this->entityManager()->getRepository(Game::class)->findAll());
    }

    public function testTimeLimitCanBeOff(): void
    {
        $game = $this->createGame(timeLimit: 0);

        $game = $this->reload($game);
        self::assertNull($game->getMatch()->settings->turnTimeLimit);
        self::assertNull($game->getTurnDeadline());

        $this->client->request('GET', '/spiel/'.$game->getId());
        self::assertSelectorNotExists('.timer');
    }

    public function testTimeLimitOfOneMinute(): void
    {
        $game = $this->createGame(timeLimit: 60);

        self::assertSame(60, $this->reload($game)->getMatch()->settings->turnTimeLimit);
    }

    public function testFinishedRoundShowsTheResult(): void
    {
        $game = $this->createGame(bots: 1, timeLimit: 0);
        $this->arrange($game, static function (RoundState $state, string $me): void {
            $state->player($me)->hand = Card::listFromCodes('HJ');
            $state->player('bot-1')->hand = Card::listFromCodes('C10', 'SA');
            $state->discardPile = [Card::fromCode('H10')];
        });

        $actionsBefore = $this->reload($game)->getRoundActions();
        self::mockTime('+754 seconds');
        $this->post('/spiel/'.$game->getId().'/legen', ['play' => 'HJ|C', 'call' => 'maumau']);
        $this->client->followRedirect();

        // Playing the jack, the call and the end of the round are three actions.
        self::assertSelectorTextContains('.result .round-stats', 'Die Runde dauerte 12:34 und hatte '.($actionsBefore + 3).' Aktionen.');

        self::assertSelectorTextContains('.result h2', 'Du gewinnst die Runde!');
        self::assertSelectorTextContains('.result', 'Strafpunkte ×2');
        self::assertSelectorTextContains('.result table', '42');
        self::assertSelectorTextContains('.result .winner', 'Anna');
        self::assertSelectorTextContains('.log', 'Anna: „Miau Miau!“');

        // The other players show their cards.
        self::assertSelectorExists('.opponents .seat-cards.revealed .card[title="Kreuz 10"]');
        self::assertSelectorExists('.opponents .seat-cards.revealed .card[title="Pik As"]');
        self::assertSelectorExists('.result .result-cards .card[title="Kreuz 10"]');

        // The result is stored for the statistics.
        $game = $this->reload($game);
        self::assertEquals(new \DateTimeImmutable('2026-12-10 12:12:34'), $game->getFinishedAt());
        $results = [];
        foreach ($game->getParticipants() as $participant) {
            $results[$participant->getName()] = [$participant->getPenaltyPoints(), $participant->isWon()];
        }
        ksort($results);
        self::assertSame(['Anna' => [0, true], 'Minka' => [42, false]], $results);
    }

    public function testGuestCannotTakeTheNameOfAnAccount(): void
    {
        $this->createUser('anna@example.com', 'Anna');

        $this->post('/spiel', $this->newGameData(['nickname' => 'aNNa']));

        self::assertResponseRedirects('/');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.notice-error', 'Den Namen „aNNa“ trägt schon ein Konto.');
        self::assertCount(0, $this->entityManager()->getRepository(Game::class)->findAll());
    }

    public function testGuestCannotTakeTheNameOfDeletedPlayers(): void
    {
        $this->post('/spiel', $this->newGameData(['nickname' => 'Gelöschter Spieler']));

        self::assertResponseRedirects('/');
        self::assertCount(0, $this->entityManager()->getRepository(Game::class)->findAll());
    }

    public function testGuestIsMarkedAtTheTable(): void
    {
        $game = $this->createGame(bots: 1);
        $this->client->request('GET', '/spiel/'.$game->getId());

        self::assertSelectorTextContains('.me', 'Anna (Gast)');
        self::assertSelectorTextNotContains('.opponents', '(Gast)');
        self::assertNull($this->humanParticipant($game)->getUser());
    }

    public function testLoggedInPlayerPlaysWithTheAccount(): void
    {
        $user = $this->createUser('bert@example.com', 'Bert');
        $this->client->loginUser($user);

        $this->client->request('GET', '/');
        self::assertSelectorTextContains('.playing-as', 'Du spielst als Bert.');
        self::assertSelectorNotExists('input[name=nickname]');

        $this->post('/spiel', $this->newGameData(['nickname' => '']));
        $game = $this->onlyGame();
        self::assertSame('Bert', $game->getSeats()[0]['name']);
        self::assertSame($user->getId()->toRfc4122(), $game->getSeats()[0]['userId']);
        self::assertSame('bert@example.com', $this->humanParticipant($game)->getUser()?->getEmail());

        $this->client->request('GET', '/spiel/'.$game->getId());
        self::assertSelectorTextContains('.me', 'Bert ·');
        self::assertSelectorTextNotContains('.me', '(Gast)');
    }

    public function testAccountOpensItsGameInAnotherBrowser(): void
    {
        $bert = $this->createUser('bert@example.com', 'Bert');
        $this->client->loginUser($bert);
        $this->post('/spiel', $this->newGameData());
        $game = $this->onlyGame();

        self::ensureKernelShutdown();
        $otherBrowser = self::createClient();
        $otherBrowser->loginUser($bert);
        $otherBrowser->request('GET', '/spiel/'.$game->getId());
        self::assertResponseIsSuccessful();

        $otherBrowser->loginUser($this->createUser('carla@example.com', 'Carla'));
        $otherBrowser->request('GET', '/spiel/'.$game->getId());
        self::assertResponseStatusCodeSame(403);
    }

    public function testLoginTakesOverTheGamesOfTheGuest(): void
    {
        $this->createUser('bert@example.com', 'Bert');
        $game = $this->createGame(bots: 1);

        $crawler = $this->client->request('GET', '/anmelden');
        $this->client->submit($crawler->selectButton('Anmelden')->form(['email' => 'bert@example.com', 'password' => self::PASSWORD]));
        self::assertResponseRedirects('/');

        $game = $this->reload($game);
        self::assertSame('Bert', $game->getSeats()[0]['name']);
        self::assertFalse($game->isGuest($game->getSeats()[0]['id']));
        $participant = $this->humanParticipant($game);
        self::assertSame('Bert', $participant->getName());
        self::assertSame('bert@example.com', $participant->getUser()?->getEmail());

        // After the logout the game belongs to the account, not to the browser.
        $crawler = $this->client->request('GET', '/');
        $this->client->submit($crawler->selectButton('Abmelden')->form());
        $this->client->request('GET', '/spiel/'.$game->getId());
        self::assertResponseStatusCodeSame(403);

        $this->client->loginUser($this->entityManager()->getRepository(User::class)->findOneBy(['email' => 'bert@example.com']));
        $this->client->request('GET', '/spiel/'.$game->getId());
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.me', 'Bert');
    }

    public function testThinkingBotIsMarked(): void
    {
        $game = $this->createGame(bots: 1);
        $this->arrange($game, static function (RoundState $state): void {
            $state->current = $state->indexOf('bot-1');
        });

        $this->client->request('GET', '/spiel/'.$game->getId());

        self::assertSelectorExists('.opponents .seat.current .thinking');
        self::assertSelectorExists('.table[data-table-bot-turn-value="true"]');
        self::assertSelectorNotExists('.seat-cards.revealed');
    }

    /**
     * Sends a form like the browser does: with the CSRF token of the page that shows the form.
     *
     * @param array<string, mixed> $parameters
     */
    private function post(string $uri, array $parameters = []): void
    {
        $formPage = '/spiel' === $uri ? '/' : preg_replace('#^(/spiel/[^/]+)/.*$#', '$1', $uri);
        $token = $this->client->request('GET', $formPage)->filter('input[name=_token]')->attr('value');
        $this->client->request('POST', $uri, ['_token' => $token, ...$parameters]);
    }

    /**
     * @param list<string> $botNames
     */
    private function createGame(int $bots = 3, int $timeLimit = 10, array $botNames = [], string $mode = 'single_round', int $roundCount = 5): Game
    {
        $this->post('/spiel', $this->newGameData([
            'bots' => $bots,
            'mode' => $mode,
            'roundCount' => $roundCount,
            'timeLimit' => $timeLimit,
            'botNames' => $botNames,
        ]));
        self::assertResponseRedirects();

        return $this->onlyGame();
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return array<string, mixed>
     */
    private function newGameData(array $data = []): array
    {
        return [...[
            'nickname' => 'Anna',
            'bots' => 1,
            'mode' => 'single_round',
            'scoreLimit' => 500,
            'roundCount' => 5,
            'startPlayer' => 'rotate',
            'timeLimit' => 0,
            'botNames' => [],
        ], ...$data];
    }

    private function humanParticipant(Game $game): GameParticipant
    {
        return $this->entityManager()->getRepository(GameParticipant::class)->findOneBy(['game' => $game, 'bot' => false])
            ?? throw new \LogicException('The game has no human player.');
    }

    private function onlyGame(): Game
    {
        $this->entityManager()->clear();
        $games = $this->entityManager()->getRepository(Game::class)->findAll();
        self::assertCount(1, $games);

        return $games[0];
    }

    private function createUser(string $email, string $playerName): User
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

    /**
     * Puts the round into a known state. By default the human player is on turn without open chain or wish.
     *
     * @param callable(RoundState, string): void $arrange
     */
    private function arrange(Game $game, callable $arrange): string
    {
        $game = $this->reload($game);
        $me = $game->getSeats()[0]['id'];
        $match = $game->getMatch();
        $state = $match->currentRound()?->state();
        self::assertNotNull($state);

        $state->current = $state->indexOf($me);
        $state->pendingDraw = 0;
        $state->wish = null;
        $state->startWishPending = false;
        $state->skips = [];
        $arrange($state, $me);

        $game->storeMatch($match, new \DateTimeImmutable());
        $game->setTurnDeadline(null === $match->settings->turnTimeLimit ? null : new \DateTimeImmutable('2026-12-10 12:00:10'));
        // A bot on turn may move at once.
        $game->setBotMoveAt(new \DateTimeImmutable('2026-12-10 12:00:00'));
        $this->entityManager()->flush();
        $this->entityManager()->clear();

        return $me;
    }

    /**
     * @return list<string>
     */
    private function hand(Game $game, string $playerId): array
    {
        $state = $this->reload($game)->getMatch()->currentRound()?->state();
        self::assertNotNull($state);

        return array_map(static fn (Card $card): string => $card->code(), $state->player($playerId)->hand);
    }

    private function reload(Game $game): Game
    {
        $this->entityManager()->clear();

        return $this->entityManager()->find(Game::class, $game->getId()) ?? throw new \LogicException('The game is gone.');
    }

    private function entityManager(): EntityManagerInterface
    {
        return self::getContainer()->get(EntityManagerInterface::class);
    }
}
