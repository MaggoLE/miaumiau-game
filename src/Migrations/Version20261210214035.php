<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261210214035 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Avatar, pending email address and upload permission of users';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        // Existing users get the default cat. A JSON column cannot be added as NOT NULL without a value.
        $this->addSql('ALTER TABLE `user` ADD pending_email VARCHAR(180) DEFAULT NULL, ADD avatar JSON DEFAULT NULL, ADD avatar_image VARCHAR(64) DEFAULT NULL, ADD avatar_upload_allowed TINYINT NOT NULL');
        $this->addSql("UPDATE `user` SET avatar = '{}'");
        $this->addSql('ALTER TABLE `user` MODIFY avatar JSON NOT NULL');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE `user` DROP pending_email, DROP avatar, DROP avatar_image, DROP avatar_upload_allowed');
    }
}
