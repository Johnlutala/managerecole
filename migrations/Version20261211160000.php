<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261211160000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Messages entre les utilisateurs et la direction de leur école.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE message_ecole (id INT AUTO_INCREMENT NOT NULL, ecole_id INT NOT NULL, interlocuteur_id INT NOT NULL, expediteur_id INT DEFAULT NULL, contenu LONGTEXT NOT NULL, de_direction TINYINT(1) NOT NULL, lu TINYINT(1) DEFAULT 0 NOT NULL, envoye_le DATETIME NOT NULL, INDEX IDX_MESSAGE_ECOLE_SCHOOL (ecole_id), INDEX IDX_MESSAGE_ECOLE_USER (interlocuteur_id), INDEX IDX_MESSAGE_ECOLE_SENDER (expediteur_id), INDEX idx_message_ecole_conversation (ecole_id, interlocuteur_id, id), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE message_ecole ADD CONSTRAINT FK_MESSAGE_ECOLE_SCHOOL FOREIGN KEY (ecole_id) REFERENCES ecole (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE message_ecole ADD CONSTRAINT FK_MESSAGE_ECOLE_USER FOREIGN KEY (interlocuteur_id) REFERENCES `user` (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE message_ecole ADD CONSTRAINT FK_MESSAGE_ECOLE_SENDER FOREIGN KEY (expediteur_id) REFERENCES `user` (id) ON DELETE SET NULL');
    }

    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException('Les messages ne peuvent pas être supprimés automatiquement.');
    }
}
