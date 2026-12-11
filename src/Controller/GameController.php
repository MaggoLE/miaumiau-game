<?php

namespace App\Controller;

use App\Entity\Game;
use App\Entity\User;
use App\Game\Card\Card;
use App\Game\Card\Suit;
use App\Game\Round\Call;
use App\Game\Round\IllegalMove;
use App\Game\Round\Play;
use App\Repository\GameTableRepository;
use App\Table\ConnectionProbe;
use App\Table\GameManager;
use App\Table\LiveUpdates;
use App\Table\TableManager;
use App\Table\TableRefused;
use App\Table\TableTopics;
use App\Table\TableView;
use App\Table\TimeIsUp;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\OptimisticLockException;
use Psr\Cache\CacheItemPoolInterface;
use Psr\Clock\ClockInterface;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;

#[Route('/spiel/{id}', requirements: ['id' => Requirement::UUID])]
#[IsCsrfTokenValid('table', methods: ['POST'])]
final class GameController extends AbstractController
{
    /** The browsers ask every 10 seconds; the server asks the hub at most once in this time. */
    private const int CONNECTION_CHECK_SECONDS = 5;

    public function __construct(
        private readonly GameManager $manager,
        private readonly GameTableRepository $tables,
        private readonly LiveUpdates $live,
        private readonly EntityManagerInterface $entityManager,
        private readonly ClockInterface $clock,
    ) {
    }

    #[Route('', name: 'game_show', methods: ['GET'])]
    public function show(#[MapEntity] Game $game, Request $request, TableView $view): Response
    {
        $playerId = $this->playerId($game, $request);

        $gameTable = $this->tables->findOneByGame($game);

        return $this->render('game/show.html.twig', [
            'table' => $view->build($game, $playerId),
            'topics' => TableTopics::forViewer($game, $playerId),
            // What the buttons at the end of the match offer
            'playAgain' => [
                'atTable' => null !== $gameTable,
                'nextBy' => $gameTable?->getNext()?->getSeats()[0]['name'] ?? null,
                'nextOpen' => $gameTable?->getNext()?->isWaiting() ?? false,
            ],
        ]);
    }

    /**
     * Another match with the same settings: against the same bots at once, or at a new waiting table
     * for a game of several humans.
     */
    #[Route('/nochmal', name: 'game_play_again', methods: ['POST'])]
    public function playAgain(#[MapEntity] Game $game, Request $request, TableManager $tableManager): Response
    {
        $playerId = $this->playerId($game, $request);
        if (!$game->getMatch()->isOver() || $game->isBot($playerId)) {
            return $this->backToTable($game);
        }

        $session = $request->getSession();
        $gameTable = $this->tables->findOneByGame($game);
        if (null === $gameTable) {
            $next = $this->manager->playAgain($game);
            $session->set('players', [...$session->get('players', []), (string) $next->getId() => $playerId]);

            return $this->redirectToRoute('game_show', ['id' => $next->getId()], Response::HTTP_SEE_OTHER);
        }

        $this->leave($game, $playerId, 'next', $request);

        $user = $this->getUser();
        $nextToken = $gameTable->getNext()?->getToken();
        $knownSeat = null === $nextToken ? null : ($session->get('tables', [])[$nextToken] ?? null);
        if (null === $knownSeat || !$gameTable->getNext()?->hasSeat($knownSeat)) {
            try {
                [$next, $seatId] = $tableManager->playAgain($gameTable, $game->seatName($playerId), $user instanceof User ? $user : null);
            } catch (TableRefused $e) {
                return $this->backToTable($game, $e->getMessage());
            }
            $session->set('tables', [...$session->get('tables', []), $next->getToken() => $seatId]);
            $nextToken = $next->getToken();
        }

        return $this->redirectToRoute('table_show', ['token' => $nextToken], Response::HTTP_SEE_OTHER);
    }

    /**
     * At the end of a match: the player goes to the lobby, and the others at the table see it.
     */
    #[Route('/verlassen', name: 'game_leave', methods: ['POST'])]
    public function leaveToLobby(#[MapEntity] Game $game, Request $request): Response
    {
        $playerId = $this->playerId($game, $request);
        if ($game->getMatch()->isOver() && !$game->isBot($playerId)) {
            $this->leave($game, $playerId, 'lobby', $request);
        }

        return $this->redirectToRoute('table_lobby', [], Response::HTTP_SEE_OTHER);
    }

    /**
     * @param 'lobby'|'next' $to
     */
    private function leave(Game $game, string $playerId, string $to, Request $request): void
    {
        if ($game->humanCount() < 2 || !$game->recordDeparture($playerId, $to, $this->clock->now())) {
            return;
        }
        try {
            $this->entityManager->flush();
        } catch (OptimisticLockException) {
            // Another player left at the same moment. This departure is not shown, which does no harm.
            return;
        }
        $this->live->gameChanged($game, $request->headers->get('X-Turbo-Request-Id'));
    }

    /**
     * Called by every browser at a table with several humans, every few seconds: ONLINE-03.
     */
    #[Route('/verbindung', name: 'game_connections', methods: ['POST'])]
    public function connections(#[MapEntity] Game $game, Request $request, ConnectionProbe $probe, CacheItemPoolInterface $cache): Response
    {
        $this->playerId($game, $request);

        // One check per game in a few seconds is enough, however many browsers ask.
        $recent = $cache->getItem('connections-'.$game->getId());
        if ($game->humanCount() < 2 || $game->getMatch()->isOver() || $recent->isHit()) {
            return new Response(status: Response::HTTP_NO_CONTENT);
        }
        $cache->save($recent->set(true)->expiresAfter(self::CONNECTION_CHECK_SECONDS));

        $connected = $probe->connectedSeats($game);
        try {
            if (null !== $connected && $this->manager->checkConnections($game, $connected)) {
                $this->live->gameChanged($game);
            }
        } catch (OptimisticLockException) {
            // A move changed the game at the same time. The next check catches up.
        }

        return new Response(status: Response::HTTP_NO_CONTENT);
    }

    #[Route('/legen', name: 'game_play', methods: ['POST'])]
    public function play(#[MapEntity] Game $game, Request $request): Response
    {
        $playerId = $this->playerId($game, $request);

        // The value is "H7", "H7 H7" or, for jacks, "CJ|H" with the wished suit.
        [$codes, $wish] = explode('|', $request->request->getString('play'), 2) + [1 => null];
        try {
            $play = new Play(
                $playerId,
                Card::listFromCodes(...explode(' ', trim($codes))),
                null === $wish ? null : Suit::from($wish),
                Call::tryFrom($request->request->getString('call')) ?? Call::None,
            );
        } catch (\InvalidArgumentException|\ValueError) {
            return $this->backToTable($game, 'Diesen Zug gibt es nicht.');
        }

        return $this->move($game, fn () => $this->manager->play($game, $play), $request);
    }

    #[Route('/ziehen', name: 'game_draw', methods: ['POST'])]
    public function draw(#[MapEntity] Game $game, Request $request): Response
    {
        $playerId = $this->playerId($game, $request);

        return $this->move($game, fn () => $this->manager->draw($game, $playerId), $request);
    }

    #[Route('/wunsch', name: 'game_wish', methods: ['POST'])]
    public function wish(#[MapEntity] Game $game, Request $request): Response
    {
        $playerId = $this->playerId($game, $request);
        $suit = Suit::tryFrom($request->request->getString('suit'));
        if (null === $suit) {
            return $this->backToTable($game, 'Diese Farbe gibt es nicht.');
        }

        return $this->move($game, fn () => $this->manager->wishStartSuit($game, $playerId, $suit), $request);
    }

    /**
     * Called by the browser to let a bot move or to end a turn whose time is up.
     */
    #[Route('/weiter', name: 'game_advance', methods: ['POST'])]
    public function advance(#[MapEntity] Game $game, Request $request): Response
    {
        $this->playerId($game, $request);

        // At a table with several humans every browser asks for the bot move. The browser sends the
        // version that it shows, so that only the first request moves.
        $version = $request->request->get('version');
        if (null !== $version && (int) $version !== $game->getVersion()) {
            return $this->backToTable($game);
        }

        return $this->move($game, fn () => $this->manager->advance($game), $request);
    }

    #[Route('/naechste-runde', name: 'game_next_round', methods: ['POST'])]
    public function nextRound(#[MapEntity] Game $game, Request $request): Response
    {
        $this->playerId($game, $request);

        return $this->move($game, fn () => $this->manager->startNextRound($game), $request);
    }

    private function move(Game $game, callable $move, Request $request): Response
    {
        $version = $game->getVersion();
        $message = null;
        try {
            $move();
        } catch (IllegalMove $e) {
            $message = \sprintf('Dieser Zug ist nicht erlaubt (Regel %s).', $e->ruleId);
        } catch (TimeIsUp) {
            // The timeout is a move as well.
            $message = 'Deine Zeit war abgelaufen, du hast eine Karte gezogen.';
        } catch (OptimisticLockException) {
            // Two requests changed the game at the same time. The page shows the current state again.
            return $this->backToTable($game);
        }

        // The other humans at the table see the move. A game against bots has no other viewer.
        if ($game->getVersion() !== $version && $game->humanCount() > 1) {
            $this->live->gameChanged($game, $request->headers->get('X-Turbo-Request-Id'));
        }

        return $this->backToTable($game, $message);
    }

    private function backToTable(Game $game, ?string $message = null): Response
    {
        if (null !== $message) {
            $this->addFlash('table', $message);
        }

        return $this->redirectToRoute('game_show', ['id' => $game->getId()], Response::HTTP_SEE_OTHER);
    }

    /**
     * The seat of the viewer: from the session of a guest, from the waiting table the guest joined, or from the account.
     */
    private function playerId(Game $game, Request $request): string
    {
        $session = $request->getSession();
        $playerId = $session->get('players', [])[(string) $game->getId()] ?? null;
        if (!\is_string($playerId) && [] !== $session->get('tables', [])) {
            $token = $this->tables->findOneByGame($game)?->getToken();
            $playerId = null === $token ? null : ($session->get('tables')[$token] ?? null);
        }
        $user = $this->getUser();
        if (!\is_string($playerId) && $user instanceof User) {
            $playerId = $game->seatOfUser($user);
        }
        if (!\is_string($playerId)) {
            throw new AccessDeniedHttpException('This game belongs to another session.');
        }

        return $playerId;
    }
}
