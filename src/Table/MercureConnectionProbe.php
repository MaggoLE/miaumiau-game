<?php

namespace App\Table;

use App\Entity\Game;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mercure\HubInterface;
use Symfony\Component\Mercure\Jwt\Grant;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Asks the subscription API of the Mercure hub (directive "subscriptions") whether a page subscribes
 * to the seat topic. The game page of every player subscribes to its seat topic, and the browser keeps
 * the connection in a hidden tab as well.
 */
#[AsAlias]
final readonly class MercureConnectionProbe implements ConnectionProbe
{
    private const string SUBSCRIPTIONS_PATH = '/.well-known/mercure/subscriptions';

    public function __construct(
        private HubInterface $hub,
        private HttpClientInterface $httpClient,
        private LoggerInterface $logger,
        #[Autowire('%env(MERCURE_URL)%')]
        private string $hubUrl,
    ) {
    }

    public function connectedSeats(Game $game): ?array
    {
        $token = $this->hub->getFactory()?->create([new Grant([Grant::ACTION_SUBSCRIBE], ['urlpattern' => [self::SUBSCRIPTIONS_PATH.'/*']])]);
        if (null === $token) {
            return null;
        }
        $base = substr($this->hubUrl, 0, -\strlen('/.well-known/mercure')).self::SUBSCRIPTIONS_PATH.'/exact/';

        $responses = [];
        foreach ($game->getSeats() as $seat) {
            if (!$seat['bot']) {
                $responses[$seat['id']] = $this->httpClient->request('GET', $base.rawurlencode(TableTopics::seat($game, $seat['id'])), [
                    'auth_bearer' => $token,
                    'timeout' => 3,
                ]);
            }
        }

        $connected = [];
        try {
            foreach ($responses as $seatId => $response) {
                if ([] !== ($response->toArray()['subscriptions'] ?? [])) {
                    $connected[] = (string) $seatId;
                }
            }
        } catch (ExceptionInterface $e) {
            $this->logger->warning('The Mercure hub did not tell the connected seats: {message}', ['message' => $e->getMessage(), 'exception' => $e]);

            return null;
        }

        return $connected;
    }
}
