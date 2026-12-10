<?php

namespace App\Controller;

use App\Table\GameManager;
use App\Table\Request\NewGameRequest;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

final class HomeController extends AbstractController
{
    #[Route('/', name: 'home', methods: ['GET'])]
    public function index(Request $request): Response
    {
        return $this->render('home/index.html.twig', [
            'nickname' => $request->getSession()->get('nickname', ''),
            'botNames' => GameManager::BOT_NAMES,
            'timeLimits' => NewGameRequest::TIME_LIMITS,
        ]);
    }

    #[Route('/spiel', name: 'game_create', methods: ['POST'])]
    public function create(#[MapRequestPayload] NewGameRequest $data, Request $request, GameManager $manager): Response
    {
        [$game, $playerId] = $manager->createGameAgainstBots(trim($data->nickname), $data->bots, $data->settings());

        $session = $request->getSession();
        $session->set('nickname', trim($data->nickname));
        $session->set('players', [...$session->get('players', []), (string) $game->getId() => $playerId]);

        return $this->redirectToRoute('game_show', ['id' => $game->getId()], Response::HTTP_SEE_OTHER);
    }
}
