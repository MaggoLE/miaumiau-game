<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261211080342 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE game_table (id BINARY(16) NOT NULL, token VARCHAR(22) NOT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, status VARCHAR(10) NOT NULL, seats JSON NOT NULL, settings JSON NOT NULL, version INT DEFAULT 1 NOT NULL, public TINYINT NOT NULL, game_id BINARY(16) DEFAULT NULL, UNIQUE INDEX UNIQ_C41AF6C95F37A13B (token), UNIQUE INDEX UNIQ_C41AF6C9E48FD905 (game_id), INDEX IDX_C41AF6C97B00651C3BB42E1D43625D9F (status, public, updated_at), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE game_table ADD CONSTRAINT FK_C41AF6C9E48FD905 FOREIGN KEY (game_id) REFERENCES game (id) ON DELETE SET NULL');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE game_table DROP FOREIGN KEY FK_C41AF6C9E48FD905');
        $this->addSql('DROP TABLE game_table');
    }
}
