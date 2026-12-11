<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261211082531 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE game_table ADD next_id BINARY(16) DEFAULT NULL');
        $this->addSql('ALTER TABLE game_table ADD CONSTRAINT FK_C41AF6C9AA23F6C8 FOREIGN KEY (next_id) REFERENCES game_table (id) ON DELETE SET NULL');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_C41AF6C9AA23F6C8 ON game_table (next_id)');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE game_table DROP FOREIGN KEY FK_C41AF6C9AA23F6C8');
        $this->addSql('DROP INDEX UNIQ_C41AF6C9AA23F6C8 ON game_table');
        $this->addSql('ALTER TABLE game_table DROP next_id');
    }
}
