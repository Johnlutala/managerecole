<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261130170000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Ajoute la rémunération configurée du personnel, utilisée pour le paiement des agents.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE remuneration_personnel (id INT AUTO_INCREMENT NOT NULL, ecole_id INT NOT NULL, professeur_id INT DEFAULT NULL, personnel_id INT DEFAULT NULL, created_by INT DEFAULT NULL, libelle VARCHAR(150) NOT NULL, montant NUMERIC(12, 2) NOT NULL, devise VARCHAR(3) NOT NULL, code VARCHAR(50) DEFAULT NULL, enabled TINYINT(1) DEFAULT NULL, deleted TINYINT(1) DEFAULT NULL, created_at DATETIME DEFAULT NULL, updated_at DATETIME DEFAULT NULL, INDEX IDX_REMUNERATION_ECOLE (ecole_id), INDEX IDX_REMUNERATION_PROF (professeur_id), INDEX IDX_REMUNERATION_USER (personnel_id), INDEX IDX_REMUNERATION_CREATEUR (created_by), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE remuneration_personnel ADD CONSTRAINT FK_REMUNERATION_ECOLE FOREIGN KEY (ecole_id) REFERENCES ecole (id)');
        $this->addSql('ALTER TABLE remuneration_personnel ADD CONSTRAINT FK_REMUNERATION_PROF FOREIGN KEY (professeur_id) REFERENCES professeur (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE remuneration_personnel ADD CONSTRAINT FK_REMUNERATION_USER FOREIGN KEY (personnel_id) REFERENCES `user` (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE remuneration_personnel ADD CONSTRAINT FK_REMUNERATION_CREATEUR FOREIGN KEY (created_by) REFERENCES `user` (id) ON DELETE SET NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE remuneration_personnel DROP FOREIGN KEY FK_REMUNERATION_ECOLE');
        $this->addSql('ALTER TABLE remuneration_personnel DROP FOREIGN KEY FK_REMUNERATION_PROF');
        $this->addSql('ALTER TABLE remuneration_personnel DROP FOREIGN KEY FK_REMUNERATION_USER');
        $this->addSql('ALTER TABLE remuneration_personnel DROP FOREIGN KEY FK_REMUNERATION_CREATEUR');
        $this->addSql('DROP TABLE remuneration_personnel');
    }
}
