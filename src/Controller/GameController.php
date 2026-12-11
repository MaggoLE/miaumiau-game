<?php

namespace App\Controller;

use App\Entity\Game;
use App\Entity\User;
use App\Game\Card\Card;
use App\Game\Card\Suit;
use App\Game\Round\Call;
use App\Game\Round\IllegalMove;
use App\Game\Round\Play;
use App\Table\GameManager;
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
    ) {
    }

    #[Route('', name: 'game_show', methods: ['GET'])]
    public function show(#[MapEntity] Game $game, Request $request, TableView $view): Response
    {
        $playerId = $this->playerId($game, $request);

        return $this->render('game/show.html.twig', [
            'table' => $view->build($game, $playerId),
            'topics' => TableTopics::forViewer($game, $playerId),
        ]);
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
     * The seat of the viewer: from the session of a guest, or from the account.
     */
    private function playerId(Game $game, Request $request): string
    {
        $playerId = $request->getSession()->get('players', [])[(string) $game->getId()] ?? null;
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
