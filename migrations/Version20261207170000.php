<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261207170000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Ajoute les avances sur salaire aux décaissements.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("ALTER TABLE depense ADD type VARCHAR(20) DEFAULT 'depense' NOT NULL, ADD professeur_id INT DEFAULT NULL, ADD personnel_id INT DEFAULT NULL, ADD mois_concerne VARCHAR(7) DEFAULT NULL, ADD retenue TINYINT(1) DEFAULT 0 NOT NULL");
        $this->addSql('ALTER TABLE depense ADD CONSTRAINT FK_DEPENSE_PROF FOREIGN KEY (professeur_id) REFERENCES professeur (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE depense ADD CONSTRAINT FK_DEPENSE_USER FOREIGN KEY (personnel_id) REFERENCES `user` (id) ON DELETE SET NULL');
        $this->addSql('CREATE INDEX IDX_DEPENSE_PROF ON depense (professeur_id)');
        $this->addSql('CREATE INDEX IDX_DEPENSE_USER ON depense (personnel_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE depense DROP FOREIGN KEY FK_DEPENSE_PROF');
        $this->addSql('ALTER TABLE depense DROP FOREIGN KEY FK_DEPENSE_USER');
        $this->addSql('DROP INDEX IDX_DEPENSE_PROF ON depense');
        $this->addSql('DROP INDEX IDX_DEPENSE_USER ON depense');
        $this->addSql('ALTER TABLE depense DROP type, DROP professeur_id, DROP personnel_id, DROP mois_concerne, DROP retenue');
    }
}
