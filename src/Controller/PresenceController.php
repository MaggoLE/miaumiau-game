<?php

namespace App\Controller;

use App\Account\Presence;
use App\Entity\Game;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Uid\Uuid;

/**
 * Receives the signs of life of the pages of logged-in players (presence_controller.js).
 */
final class PresenceController extends AbstractController
{
    #[Route('/anwesenheit', name: 'presence', methods: ['POST'])]
    #[IsCsrfTokenValid('presence')]
    public function ping(Request $request, Presence $presence, EntityManagerInterface $entityManager): Response
    {
        $user = $this->getUser();
        if (!$user instanceof User) {
            return new Response(status: Response::HTTP_NO_CONTENT);
        }

        if ($request->request->getBoolean('gone')) {
            $presence->gone($user);
        } else {
            $gameId = $request->request->getString('game');
            $game = Uuid::isValid($gameId) ? $entityManager->find(Game::class, $gameId) : null;
            $presence->seen($user, $game);
        }

        return new Response(status: Response::HTTP_NO_CONTENT);
    }
}
