<?php

namespace App\Tests\Stub;

use Symfony\Component\Mercure\HubInterface;
use Symfony\Component\Mercure\Jwt\TokenFactoryInterface;
use Symfony\Component\Mercure\ProtocolVersion;
use Symfony\Component\Mercure\Update;

/**
 * Replaces the Mercure hub in tests (config/services.yaml, when@test): it records the updates instead
 * of sending them. Tokens and cookies come from the real hub.
 */
final class RecordingHub implements HubInterface
{
    /** @var list<Update> */
    private static array $updates = [];

    public function __construct(
        private readonly HubInterface $inner,
    ) {
    }

    /**
     * @return list<string> the topics of the recorded updates, in order
     */
    public static function topics(): array
    {
        return array_merge(...array_map(static fn (Update $update): array => $update->getTopics(), self::$updates));
    }

    /**
     * @return list<string> the data of the recorded updates to the topic, in order
     */
    public static function dataFor(string $topic): array
    {
        return array_values(array_map(
            static fn (Update $update): string => $update->getData(),
            array_filter(self::$updates, static fn (Update $update): bool => \in_array($topic, $update->getTopics(), true)),
        ));
    }

    public static function reset(): void
    {
        self::$updates = [];
    }

    public function publish(Update $update): string
    {
        self::$updates[] = $update;

        return 'urn:uuid:'.\count(self::$updates);
    }

    public function getPublicUrl(): string
    {
        return $this->inner->getPublicUrl();
    }

    public function getFactory(): ?TokenFactoryInterface
    {
        return $this->inner->getFactory();
    }

    public function getProtocolVersion(): ProtocolVersion
    {
        return $this->inner->getProtocolVersion();
    }

    public function getCookieName(): string
    {
        return $this->inner->getCookieName();
    }
}
