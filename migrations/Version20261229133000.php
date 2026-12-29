<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261229133000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Ajoute la configuration des tranches de paiement des frais scolaires.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE frais_scolaire ADD tranches JSON DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE frais_scolaire DROP tranches');
    }
}
