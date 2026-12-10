<?php

namespace App\Tests\Account;

use App\Account\Avatar;
use PHPUnit\Framework\TestCase;

final class AvatarTest extends TestCase
{
    public function testSameSeedGivesTheSameCat(): void
    {
        self::assertEquals(Avatar::fromSeed('Minka'), Avatar::fromSeed('Minka'));
    }

    public function testUnknownOptionsFallBackToTheDefaultCat(): void
    {
        self::assertEquals(new Avatar(), Avatar::fromArray(['fur' => 'green', 'pattern' => 'tabby']));
        self::assertEquals(new Avatar(), Avatar::fromArray([]));
    }

    public function testRandomCatsUseKnownOptions(): void
    {
        for ($i = 0; $i < 50; ++$i) {
            $avatar = Avatar::random();
            self::assertEquals($avatar, Avatar::fromArray($avatar->toArray()));
        }
    }
}
