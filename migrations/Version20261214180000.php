<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261214180000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Derniere activite mobile par utilisateur.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE mobile_presence (user_id INT NOT NULL, last_seen_at DATETIME NOT NULL, PRIMARY KEY(user_id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE mobile_presence ADD CONSTRAINT FK_MOBILE_PRESENCE_USER FOREIGN KEY (user_id) REFERENCES `user` (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE mobile_presence');
    }
}
