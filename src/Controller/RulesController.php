<?php

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * The rules for players. Game-Rules.md stays the source: RulesPageTest checks that the page covers every rule.
 */
final class RulesController extends AbstractController
{
    #[Route('/spielregeln', name: 'rules', methods: ['GET'])]
    public function index(): Response
    {
        return $this->render('rules/index.html.twig');
    }
}
