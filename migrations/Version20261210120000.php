<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261210120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Historique des modifications des configurations financières.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE historique_configuration_finance (id INT AUTO_INCREMENT NOT NULL, ecole_id INT NOT NULL, auteur_id INT NOT NULL, type VARCHAR(20) NOT NULL, beneficiaire VARCHAR(255) NOT NULL, avant JSON NOT NULL, apres JSON NOT NULL, modifie_le DATETIME NOT NULL, INDEX IDX_HCF_ECOLE (ecole_id), INDEX IDX_HCF_AUTEUR (auteur_id), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE historique_configuration_finance ADD CONSTRAINT FK_HCF_ECOLE FOREIGN KEY (ecole_id) REFERENCES ecole (id)');
        $this->addSql('ALTER TABLE historique_configuration_finance ADD CONSTRAINT FK_HCF_AUTEUR FOREIGN KEY (auteur_id) REFERENCES `user` (id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE historique_configuration_finance');
    }
}
