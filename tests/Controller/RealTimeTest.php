<?php

namespace App\Tests\Controller;

use App\Entity\Game;
use App\Entity\GameParticipant;
use App\Table\TableTopics;
use App\Tests\ResetsDatabase;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class RealTimeTest extends WebTestCase
{
    use ResetsDatabase;

    public function testTheTableSubscribesToItsTopicsAndTheOwnSeatOnly(): void
    {
        $client = self::createClient();
        self::resetDatabase();
        $crawler = $client->request('GET', '/');
        $client->submit($crawler->selectButton('Spiel starten')->form(['nickname' => 'Anna']));
        $crawler = $client->followRedirect();

        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $game = $entityManager->getRepository(Game::class)->findOneBy([]);
        self::assertInstanceOf(Game::class, $game);
        $seat = $entityManager->getRepository(GameParticipant::class)->findOneBy(['game' => $game, 'bot' => false])?->getSeatId() ?? '';
        $topics = TableTopics::forViewer($game, $seat);

        $source = $crawler->filter('turbo-mercure-stream-source');
        self::assertCount(1, $source);
        self::assertStringStartsWith('/.well-known/mercure?', (string) $source->attr('src'));
        foreach ($topics as $topic) {
            self::assertStringContainsString(rawurlencode($topic), (string) $source->attr('src'));
        }

        $cookie = $client->getCookieJar()->get('mercure_access_token', '/.well-known/mercure');
        self::assertNotNull($cookie);
        self::assertTrue($cookie->isHttpOnly());
        $claims = json_decode(base64_decode(strtr(explode('.', $cookie->getValue())[1], '-_', '+/')), true);
        $granted = [];
        foreach ($claims['authorization_details'] as $detail) {
            self::assertSame(['subscribe'], $detail['actions']);
            array_push($granted, ...array_column($detail['topics'], 'match'));
        }
        sort($granted);
        sort($topics);
        self::assertSame($topics, $granted, 'The cookie allows exactly the table and the seat of the viewer.');
        self::assertNotContains(TableTopics::seat($game, 'bot-1'), $granted);
    }
}
