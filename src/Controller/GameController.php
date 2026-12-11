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
use App\Table\GameManager;
use App\Table\TableManager;
use App\Table\TableRefused;
use App\Table\TableTopics;
use App\Table\TableView;
use App\Table\TimeIsUp;
use Doctrine\ORM\OptimisticLockException;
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
    public function __construct(
        private readonly GameManager $manager,
        private readonly GameTableRepository $tables,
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

        return $this->move($game, fn () => $this->manager->play($game, $play));
    }

    #[Route('/ziehen', name: 'game_draw', methods: ['POST'])]
    public function draw(#[MapEntity] Game $game, Request $request): Response
    {
        $playerId = $this->playerId($game, $request);

        return $this->move($game, fn () => $this->manager->draw($game, $playerId));
    }

    #[Route('/wunsch', name: 'game_wish', methods: ['POST'])]
    public function wish(#[MapEntity] Game $game, Request $request): Response
    {
        $playerId = $this->playerId($game, $request);
        $suit = Suit::tryFrom($request->request->getString('suit'));
        if (null === $suit) {
            return $this->backToTable($game, 'Diese Farbe gibt es nicht.');
        }

        return $this->move($game, fn () => $this->manager->wishStartSuit($game, $playerId, $suit));
    }

    /**
     * Called by the browser to let a bot move or to end a turn whose time is up.
     */
    #[Route('/weiter', name: 'game_advance', methods: ['POST'])]
    public function advance(#[MapEntity] Game $game, Request $request): Response
    {
        $this->playerId($game, $request);

        return $this->move($game, fn () => $this->manager->advance($game));
    }

    #[Route('/naechste-runde', name: 'game_next_round', methods: ['POST'])]
    public function nextRound(#[MapEntity] Game $game, Request $request): Response
    {
        $this->playerId($game, $request);

        return $this->move($game, fn () => $this->manager->startNextRound($game));
    }

    private function move(Game $game, callable $move): Response
    {
        try {
            $move();
        } catch (IllegalMove $e) {
            return $this->backToTable($game, \sprintf('Dieser Zug ist nicht erlaubt (Regel %s).', $e->ruleId));
        } catch (TimeIsUp) {
            return $this->backToTable($game, 'Deine Zeit war abgelaufen, du hast eine Karte gezogen.');
        } catch (OptimisticLockException) {
            // Two requests changed the game at the same time. The page shows the current state again.
        }

        return $this->backToTable($game);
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
