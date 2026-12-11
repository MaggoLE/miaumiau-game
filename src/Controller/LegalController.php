<?php

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Impressum and Datenschutzerklärung. The details of the operator come from .env.local on the server,
 * so that the name and the address are not in the repository.
 */
final class LegalController extends AbstractController
{
    public function __construct(
        #[Autowire(env: 'LEGAL_NAME')] private readonly string $name,
        #[Autowire(env: 'LEGAL_ADDRESS')] private readonly string $address,
        #[Autowire(env: 'LEGAL_EMAIL')] private readonly string $email,
    ) {
    }

    #[Route('/impressum', name: 'legal_imprint', methods: ['GET'])]
    public function imprint(): Response
    {
        return $this->render('legal/imprint.html.twig', ['operator' => $this->operator()]);
    }

    #[Route('/datenschutz', name: 'legal_privacy', methods: ['GET'])]
    public function privacy(): Response
    {
        return $this->render('legal/privacy.html.twig', ['operator' => $this->operator()]);
    }

    /**
     * @return array{name: string, address: list<string>, email: string}|null null when a detail is missing
     */
    private function operator(): ?array
    {
        if ('' === trim($this->name) || '' === trim($this->address) || '' === trim($this->email)) {
            return null;
        }

        // LEGAL_ADDRESS separates the lines with commas: "Straße 1, 12345 Ort"
        return [
            'name' => trim($this->name),
            'address' => array_values(array_filter(array_map(trim(...), explode(',', $this->address)))),
            'email' => trim($this->email),
        ];
    }
}
