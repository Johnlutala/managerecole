<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261208160000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Historique du taux USD/CDF et taux appliqué aux opérations financières.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE taux_change (id INT AUTO_INCREMENT NOT NULL, auteur_id INT NOT NULL, cdf_par_usd NUMERIC(16, 4) NOT NULL, debut DATETIME NOT NULL, INDEX IDX_TAUX_AUTEUR (auteur_id), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE taux_change ADD CONSTRAINT FK_TAUX_AUTEUR FOREIGN KEY (auteur_id) REFERENCES `user` (id)');
        foreach (['paiement', 'paiement_personnel', 'depense'] as $table) {
            $this->addSql("ALTER TABLE $table ADD taux_change NUMERIC(16, 4) DEFAULT NULL");
        }
    }

    public function down(Schema $schema): void
    {
        foreach (['paiement', 'paiement_personnel', 'depense'] as $table) {
            $this->addSql("ALTER TABLE $table DROP taux_change");
        }
        $this->addSql('DROP TABLE taux_change');
    }
}
