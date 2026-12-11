<?php

namespace App\Tests\Controller;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class LegalPagesTest extends WebTestCase
{
    public function testEveryPageLinksToTheImprintAndThePrivacyPage(): void
    {
        $client = self::createClient();
        $client->request('GET', '/spielregeln');

        self::assertSelectorExists('.site-footer a[href="/impressum"]');
        self::assertSelectorExists('.site-footer a[href="/datenschutz"]');
    }

    public function testTheImprintShowsTheOperatorFromTheEnvironment(): void
    {
        $client = self::createClient();
        $crawler = $client->request('GET', '/impressum');

        self::assertResponseIsSuccessful();
        $text = $crawler->filter('.legal')->text();
        self::assertStringContainsString('Erika Mustermann', $text);
        self::assertStringContainsString('Musterstraße 1', $text);
        self::assertStringContainsString('12345 Musterstadt', $text);
        self::assertSelectorExists('.legal a[href="mailto:kontakt@example.com"]');
        self::assertSelectorNotExists('.legal .notice-error');
    }

    public function testThePrivacyPageNamesTheOperatorAndTheOnlineStatus(): void
    {
        $client = self::createClient();
        $crawler = $client->request('GET', '/datenschutz');

        self::assertResponseIsSuccessful();
        $text = $crawler->filter('.legal')->text();
        self::assertStringContainsString('Erika Mustermann', $text);
        self::assertStringContainsString('Online-Status in der Lobby', $text);
        self::assertStringContainsString('nach 90 Tagen', $text);
    }

    public function testTheRegistrationFormLinksToThePrivacyPage(): void
    {
        $client = self::createClient();
        $client->request('GET', '/registrieren');

        self::assertSelectorExists('form a[href="/datenschutz"]');
    }

    public function testAnUnknownPageShowsTheGermanErrorPage(): void
    {
        $client = self::createClient(['debug' => false]);
        $client->request('GET', '/gibt-es-nicht');

        self::assertResponseStatusCodeSame(404);
        self::assertSelectorTextContains('h1', 'Seite nicht gefunden');
        self::assertSelectorExists('a[href="/"]');
    }
}
