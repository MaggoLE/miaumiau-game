<?php

namespace App\Controller;

use App\Game\GameMatch\MatchSettings;
use App\Table\GameManager;
use App\Table\Request\NewGameRequest;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;

final class HomeController extends AbstractController
{
    #[Route('/', name: 'home', methods: ['GET'])]
    public function index(Request $request): Response
    {
        $session = $request->getSession();

        return $this->render('home/index.html.twig', [
            'nickname' => $session->get('nickname', ''),
            'botNames' => $session->get('botNames', []) + NewGameRequest::DEFAULT_BOT_NAMES,
            'botCount' => $session->get('botCount', 2),
            'timeLimits' => NewGameRequest::TIME_LIMITS,
            'maxRoundCount' => MatchSettings::MAX_ROUND_COUNT,
        ]);
    }

    #[Route('/spiel', name: 'game_create', methods: ['POST'])]
    #[IsCsrfTokenValid('new-game')]
    public function create(#[MapRequestPayload] NewGameRequest $data, Request $request, GameManager $manager): Response
    {
        $botNames = $data->botNames();
        [$game, $playerId] = $manager->createGameAgainstBots(trim($data->nickname), $botNames, $data->settings());

        // The form remembers the last choices.
        $session = $request->getSession();
        $session->set('nickname', trim($data->nickname));
        $session->set('botCount', $data->bots);
        $session->set('botNames', $botNames);
        $session->set('players', [...$session->get('players', []), (string) $game->getId() => $playerId]);

        return $this->redirectToRoute('game_show', ['id' => $game->getId()], Response::HTTP_SEE_OTHER);
    }
}
