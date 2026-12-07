<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261207190000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Autorisations de paie et de décaissement (validation admin/promoteur).';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE autorisation_paie (id INT AUTO_INCREMENT NOT NULL, ecole_id INT NOT NULL, demandeur_id INT NOT NULL, validateur_id INT DEFAULT NULL, depense_id INT DEFAULT NULL, type VARCHAR(20) NOT NULL, mois VARCHAR(7) DEFAULT NULL, montant NUMERIC(12, 2) DEFAULT NULL, devise VARCHAR(3) DEFAULT NULL, payload JSON DEFAULT NULL, statut VARCHAR(20) NOT NULL, motif LONGTEXT DEFAULT NULL, created_at DATETIME NOT NULL, decide_le DATETIME DEFAULT NULL, INDEX IDX_AUTORISATION_ECOLE (ecole_id), INDEX IDX_AUTORISATION_DEMANDEUR (demandeur_id), INDEX IDX_AUTORISATION_VALIDATEUR (validateur_id), INDEX IDX_AUTORISATION_DEPENSE (depense_id), INDEX idx_autorisation_lookup (ecole_id, type, mois, statut), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE autorisation_paie ADD CONSTRAINT FK_AUTORISATION_ECOLE FOREIGN KEY (ecole_id) REFERENCES ecole (id)');
        $this->addSql('ALTER TABLE autorisation_paie ADD CONSTRAINT FK_AUTORISATION_DEMANDEUR FOREIGN KEY (demandeur_id) REFERENCES `user` (id)');
        $this->addSql('ALTER TABLE autorisation_paie ADD CONSTRAINT FK_AUTORISATION_VALIDATEUR FOREIGN KEY (validateur_id) REFERENCES `user` (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE autorisation_paie ADD CONSTRAINT FK_AUTORISATION_DEPENSE FOREIGN KEY (depense_id) REFERENCES depense (id) ON DELETE SET NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE autorisation_paie');
    }
}
