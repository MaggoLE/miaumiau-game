<?php

namespace App\Tests\Controller;

use App\Entity\User;
use App\Tests\ResetsDatabase;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class RulesPageTest extends WebTestCase
{
    use ResetsDatabase;

    public function testGuestsSeeTheRules(): void
    {
        $client = self::createClient();
        $client->request('GET', '/');
        $client->clickLink('Spielregeln');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Spielregeln');
        self::assertSelectorExists('.rules-toc a[href="#bube"]');
    }

    /**
     * Game-Rules.md is the source of the rules. Every rule in force needs a section of the page
     * that explains it, marked with data-rules, so a new rule cannot be forgotten on the page.
     */
    public function testThePageCoversEveryRule(): void
    {
        $rules = (string) file_get_contents(__DIR__.'/../../Game-Rules.md');
        preg_match_all('/^- \*\*([A-Z]+-\d+) –/m', $rules, $matches);
        self::assertNotEmpty($matches[1]);

        $crawler = self::createClient()->request('GET', '/spielregeln');
        $covered = [];
        foreach ($crawler->filter('[data-rules]') as $section) {
            array_push($covered, ...explode(' ', (string) $section->getAttribute('data-rules')));
        }

        self::assertSame([], array_values(array_diff($matches[1], $covered)), 'These rules are missing on the rules page.');
        self::assertSame([], array_values(array_diff($covered, $matches[1])), 'The rules page names rules that Game-Rules.md does not have.');
    }

    public function testAtTheTableTheRulesOpenInANewTab(): void
    {
        $client = self::createClient();
        self::resetDatabase();
        $crawler = $client->request('GET', '/');
        $client->submit($crawler->selectButton('Spiel starten')->form(['nickname' => 'Anna']));
        $crawler = $client->followRedirect();

        self::assertSelectorExists('.table');
        self::assertSame('_blank', $crawler->selectLink('Spielregeln')->attr('target'));
    }

    public function testRulesLinkFollowsTheProfileLink(): void
    {
        $client = self::createClient();
        self::resetDatabase();
        $user = new User(new \DateTimeImmutable('2026-12-01'));
        $user->setEmail('anna@example.com');
        $user->setPlayerName('Anna');
        $user->setPassword('-');
        $user->markVerified();
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $entityManager->persist($user);
        $entityManager->flush();
        $client->loginUser($user);

        $crawler = $client->request('GET', '/');

        self::assertSame(['Anna', 'Spielregeln'], $crawler->filter('.account-nav a')->slice(0, 2)->each(static fn ($link): string => trim($link->text())));
    }
}
