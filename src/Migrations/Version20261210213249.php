<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261210213249 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE game_participant (id INT AUTO_INCREMENT NOT NULL, penalty_points INT DEFAULT NULL, won TINYINT DEFAULT NULL, seat_id VARCHAR(20) NOT NULL, name VARCHAR(20) NOT NULL, bot TINYINT NOT NULL, user_id BINARY(16) DEFAULT NULL, game_id BINARY(16) NOT NULL, UNIQUE INDEX UNIQ_9CA2913E48FD905C1DAFE35 (game_id, seat_id), INDEX IDX_9CA2913A76ED395 (user_id), INDEX IDX_9CA2913E48FD905 (game_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE game_participant ADD CONSTRAINT FK_9CA2913A76ED395 FOREIGN KEY (user_id) REFERENCES `user` (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE game_participant ADD CONSTRAINT FK_9CA2913E48FD905 FOREIGN KEY (game_id) REFERENCES game (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE game ADD finished_at DATETIME DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE game_participant DROP FOREIGN KEY FK_9CA2913A76ED395');
        $this->addSql('ALTER TABLE game_participant DROP FOREIGN KEY FK_9CA2913E48FD905');
        $this->addSql('DROP TABLE game_participant');
        $this->addSql('ALTER TABLE game DROP finished_at');
    }
}
