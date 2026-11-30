<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261130161500 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Ajoute les paiements du personnel, comptés comme sorties de caisse.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE paiement_personnel (id INT AUTO_INCREMENT NOT NULL, ecole_id INT NOT NULL, professeur_id INT DEFAULT NULL, personnel_id INT DEFAULT NULL, agent_id INT NOT NULL, created_by INT DEFAULT NULL, libelle VARCHAR(150) NOT NULL, montant NUMERIC(12, 2) NOT NULL, devise VARCHAR(3) NOT NULL, mode_paiement VARCHAR(30) NOT NULL, paye_le DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\', reference VARCHAR(80) NOT NULL, observation LONGTEXT DEFAULT NULL, code VARCHAR(50) DEFAULT NULL, enabled TINYINT(1) DEFAULT NULL, deleted TINYINT(1) DEFAULT NULL, created_at DATETIME DEFAULT NULL, updated_at DATETIME DEFAULT NULL, UNIQUE INDEX UNIQ_PAIEMENT_PERSONNEL_REFERENCE (reference), INDEX IDX_PAIEMENT_PERSONNEL_ECOLE (ecole_id), INDEX IDX_PAIEMENT_PERSONNEL_PROF (professeur_id), INDEX IDX_PAIEMENT_PERSONNEL_USER (personnel_id), INDEX IDX_PAIEMENT_PERSONNEL_AGENT (agent_id), INDEX IDX_PAIEMENT_PERSONNEL_CREATEUR (created_by), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE paiement_personnel ADD CONSTRAINT FK_PAIEMENT_PERSONNEL_ECOLE FOREIGN KEY (ecole_id) REFERENCES ecole (id)');
        $this->addSql('ALTER TABLE paiement_personnel ADD CONSTRAINT FK_PAIEMENT_PERSONNEL_PROF FOREIGN KEY (professeur_id) REFERENCES professeur (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE paiement_personnel ADD CONSTRAINT FK_PAIEMENT_PERSONNEL_USER FOREIGN KEY (personnel_id) REFERENCES `user` (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE paiement_personnel ADD CONSTRAINT FK_PAIEMENT_PERSONNEL_AGENT FOREIGN KEY (agent_id) REFERENCES `user` (id)');
        $this->addSql('ALTER TABLE paiement_personnel ADD CONSTRAINT FK_PAIEMENT_PERSONNEL_CREATEUR FOREIGN KEY (created_by) REFERENCES `user` (id) ON DELETE SET NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE paiement_personnel DROP FOREIGN KEY FK_PAIEMENT_PERSONNEL_ECOLE');
        $this->addSql('ALTER TABLE paiement_personnel DROP FOREIGN KEY FK_PAIEMENT_PERSONNEL_PROF');
        $this->addSql('ALTER TABLE paiement_personnel DROP FOREIGN KEY FK_PAIEMENT_PERSONNEL_USER');
        $this->addSql('ALTER TABLE paiement_personnel DROP FOREIGN KEY FK_PAIEMENT_PERSONNEL_AGENT');
        $this->addSql('ALTER TABLE paiement_personnel DROP FOREIGN KEY FK_PAIEMENT_PERSONNEL_CREATEUR');
        $this->addSql('DROP TABLE paiement_personnel');
    }
}
