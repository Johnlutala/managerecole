<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261221170000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Enregistre le mois de paie pour empêcher les paiements en double.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE paiement_personnel ADD mois_paie VARCHAR(7) DEFAULT NULL');
        $this->addSql('CREATE INDEX IDX_PAIEMENT_PERSONNEL_MOIS ON paiement_personnel (ecole_id, mois_paie)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX IDX_PAIEMENT_PERSONNEL_MOIS ON paiement_personnel');
        $this->addSql('ALTER TABLE paiement_personnel DROP mois_paie');
    }
}
