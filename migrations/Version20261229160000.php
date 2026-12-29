<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261229160000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Ajoute les politiques de rémunération par fonction et unité travaillée.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE remuneration_personnel ADD fonction_id INT DEFAULT NULL');
        $this->addSql("ALTER TABLE remuneration_personnel ADD cible_type VARCHAR(20) NOT NULL DEFAULT 'agent'");
        $this->addSql("ALTER TABLE remuneration_personnel ADD politique VARCHAR(10) NOT NULL DEFAULT 'fixe'");
        $this->addSql('ALTER TABLE remuneration_personnel ADD unites_mensuelles NUMERIC(8, 2) DEFAULT NULL');
        $this->addSql('CREATE INDEX IDX_REMUNERATION_FONCTION ON remuneration_personnel (fonction_id)');
        $this->addSql('ALTER TABLE remuneration_personnel ADD CONSTRAINT FK_REMUNERATION_FONCTION FOREIGN KEY (fonction_id) REFERENCES fonction (id) ON DELETE SET NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE remuneration_personnel DROP FOREIGN KEY FK_REMUNERATION_FONCTION');
        $this->addSql('DROP INDEX IDX_REMUNERATION_FONCTION ON remuneration_personnel');
        $this->addSql('ALTER TABLE remuneration_personnel DROP fonction_id');
        $this->addSql('ALTER TABLE remuneration_personnel DROP cible_type');
        $this->addSql('ALTER TABLE remuneration_personnel DROP politique');
        $this->addSql('ALTER TABLE remuneration_personnel DROP unites_mensuelles');
    }
}
