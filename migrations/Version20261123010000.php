<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261123010000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create parent and school messaging.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("CREATE TABLE message_parent (
            id INT AUTO_INCREMENT NOT NULL,
            parent_id INT NOT NULL,
            ecole_id INT NOT NULL,
            expediteur_id INT NOT NULL,
            contenu LONGTEXT NOT NULL,
            de_parent TINYINT(1) NOT NULL,
            envoye_le DATETIME NOT NULL COMMENT '(DC2Type:datetime_immutable)',
            INDEX idx_message_parent_conversation (parent_id, ecole_id, id),
            INDEX idx_message_parent_ecole (ecole_id),
            INDEX idx_message_parent_expediteur (expediteur_id),
            PRIMARY KEY(id)
        ) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB");
        $this->addSql('ALTER TABLE message_parent ADD CONSTRAINT fk_message_parent_parent FOREIGN KEY (parent_id) REFERENCES parents (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE message_parent ADD CONSTRAINT fk_message_parent_ecole FOREIGN KEY (ecole_id) REFERENCES ecole (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE message_parent ADD CONSTRAINT fk_message_parent_expediteur FOREIGN KEY (expediteur_id) REFERENCES `user` (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE message_parent');
    }
}
