<?php

namespace App\Tests;

use Doctrine\ORM\EntityManagerInterface;

/**
 * Empties the tables before a test, so that no test sees the data of another.
 */
trait ResetsDatabase
{
    private static function resetDatabase(): void
    {
        $connection = self::getContainer()->get(EntityManagerInterface::class)->getConnection();
        foreach (['game_table', 'game_participant', 'game', 'login_event', '`user`'] as $table) {
            $connection->executeStatement('DELETE FROM '.$table);
        }
    }
}
