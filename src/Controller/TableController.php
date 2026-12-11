<?php

namespace App\Controller;

use App\Entity\GameTable;
use App\Entity\User;
use App\Account\Presence;
use App\Repository\GameTableRepository;
use App\Repository\UserRepository;
use App\Table\Request\NewTableRequest;
use App\Table\TableManager;
use App\Table\TableRefused;
use App\Table\TableTopics;
use Doctrine\ORM\OptimisticLockException;
use Psr\Clock\ClockInterface;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;

/**
 * Tables for several humans: the lobby, opening a table and the waiting room until the game starts.
 */
final class TableController extends AbstractController
{
    public function __construct(
        private readonly TableManager $tables,
    ) {
    }

    #[Route('/tische', name: 'table_lobby', methods: ['GET'])]
    public function lobby(Request $request, GameTableRepository $repository, ClockInterface $clock, UserRepository $users, Presence $presence): Response
    {
        return $this->render('table/lobby.html.twig', [
            'tables' => $repository->findOpen($clock->now()),
            'players' => $presence->list($users->findForPresenceList()),
            'refreshSeconds' => Presence::PING_SECONDS,
            'topic' => TableTopics::lobby(),
            'nickname' => $request->getSession()->get('nickname', ''),
            'timeLimits' => NewTableRequest::TIME_LIMITS,
            'defaultTimeLimit' => new NewTableRequest()->timeLimit,
        ]);
    }

    #[Route('/tische', name: 'table_open', methods: ['POST'])]
    #[IsCsrfTokenValid('new-table')]
    public function open(#[MapRequestPayload] NewTableRequest $data, Request $request): Response
    {
        try {
            [$table, $seatId] = $this->tables->open($data, $this->user());
        } catch (TableRefused $e) {
            $this->addFlash('error', $e->getMessage());

            return $this->redirectToRoute('table_lobby', status: Response::HTTP_SEE_OTHER);
        }
        $this->rememberSeat($request, $table, $seatId, $data->nickname);

        return $this->toTable($table);
    }

    #[Route('/tisch/{token}', name: 'table_show', methods: ['GET'])]
    public function show(#[MapEntity(mapping: ['token' => 'token'])] GameTable $table, Request $request): Response
    {
        $seatId = $this->seatId($table, $request);
        $game = $table->getGame();
        if (null !== $game && null !== $seatId) {
            $session = $request->getSession();
            $session->set('players', [...$session->get('players', []), (string) $game->getId() => $seatId]);

            return $this->redirectToRoute('game_show', ['id' => $game->getId()], Response::HTTP_SEE_OTHER);
        }

        return $this->render('table/show.html.twig', [
            'table' => $table,
            'seatId' => $seatId,
            'topic' => TableTopics::waitingTable($table),
            'nickname' => $request->getSession()->get('nickname', ''),
        ]);
    }

    #[Route('/tisch/{token}/beitreten', name: 'table_join', methods: ['POST'])]
    #[IsCsrfTokenValid('game-table')]
    public function join(#[MapEntity(mapping: ['token' => 'token'])] GameTable $table, Request $request): Response
    {
        if (null !== $this->seatId($table, $request)) {
            return $this->toTable($table);
        }
        $nickname = $request->getPayload()->getString('nickname');

        return $this->act($table, function () use ($table, $request, $nickname): void {
            $seatId = $this->tables->join($table, mb_substr($nickname, 0, 20), $this->user());
            $this->rememberSeat($request, $table, $seatId, $nickname);
        });
    }

    #[Route('/tisch/{token}/verlassen', name: 'table_leave', methods: ['POST'])]
    #[IsCsrfTokenValid('game-table')]
    public function leave(#[MapEntity(mapping: ['token' => 'token'])] GameTable $table, Request $request): Response
    {
        $seatId = $this->seatId($table, $request);
        $response = $this->act($table, fn () => null === $seatId ? null : $this->tables->leave($table, $seatId));
        if (!$table->hasSeat((string) $seatId)) {
            $this->addFlash('success', 'Du hast den Tisch verlassen.');

            return $this->redirectToRoute('table_lobby', status: Response::HTTP_SEE_OTHER);
        }

        return $response;
    }

    #[Route('/tisch/{token}/bot', name: 'table_add_bot', methods: ['POST'])]
    #[IsCsrfTokenValid('game-table')]
    public function addBot(#[MapEntity(mapping: ['token' => 'token'])] GameTable $table, Request $request): Response
    {
        $seatId = (string) $this->seatId($table, $request);

        return $this->act($table, fn () => $this->tables->addBot($table, $seatId));
    }

    #[Route('/tisch/{token}/entfernen', name: 'table_remove_seat', methods: ['POST'])]
    #[IsCsrfTokenValid('game-table')]
    public function removeSeat(#[MapEntity(mapping: ['token' => 'token'])] GameTable $table, Request $request): Response
    {
        $seatId = (string) $this->seatId($table, $request);
        $removed = $request->getPayload()->getString('seat');

        return $this->act($table, fn () => $this->tables->removeSeat($table, $seatId, $removed));
    }

    #[Route('/tisch/{token}/starten', name: 'table_start', methods: ['POST'])]
    #[IsCsrfTokenValid('game-table')]
    public function start(#[MapEntity(mapping: ['token' => 'token'])] GameTable $table, Request $request): Response
    {
        $seatId = (string) $this->seatId($table, $request);

        return $this->act($table, fn () => $this->tables->start($table, $seatId));
    }

    /**
     * Runs an action and goes back to the table. A refused action shows its message.
     */
    private function act(GameTable $table, \Closure $action): Response
    {
        try {
            $action();
        } catch (TableRefused $e) {
            $this->addFlash('error', $e->getMessage());
        } catch (OptimisticLockException) {
            $this->addFlash('error', 'Gerade hat sich am Tisch etwas geändert. Versuche es bitte noch einmal.');
        }

        return $this->toTable($table);
    }

    /**
     * The seat of the viewer: from the session of a guest, or from the account.
     */
    private function seatId(GameTable $table, Request $request): ?string
    {
        $seatId = $request->getSession()->get('tables', [])[$table->getToken()] ?? null;
        if (\is_string($seatId) && $table->hasSeat($seatId)) {
            return $seatId;
        }
        $user = $this->user();

        return null === $user ? null : $table->seatOfUser($user);
    }

    private function rememberSeat(Request $request, GameTable $table, string $seatId, string $nickname): void
    {
        $session = $request->getSession();
        $session->set('tables', [...$session->get('tables', []), $table->getToken() => $seatId]);
        if (null === $this->user()) {
            $session->set('nickname', trim($nickname));
        }
    }

    private function toTable(GameTable $table): Response
    {
        return $this->redirectToRoute('table_show', ['token' => $table->getToken()], Response::HTTP_SEE_OTHER);
    }

    private function user(): ?User
    {
        $user = $this->getUser();

        return $user instanceof User ? $user : null;
    }
}
