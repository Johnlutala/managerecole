<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261207180000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Espace personnel : fonctions, fiches du personnel et lien avec la paie.';
    }

    public function up(Schema $schema): void
    {
        $commun = 'code VARCHAR(50) DEFAULT NULL, enabled TINYINT(1) DEFAULT NULL, deleted TINYINT(1) DEFAULT NULL, created_at DATETIME DEFAULT NULL, updated_at DATETIME DEFAULT NULL, created_by INT DEFAULT NULL';

        $this->addSql("CREATE TABLE fonction (id INT AUTO_INCREMENT NOT NULL, nom VARCHAR(80) NOT NULL, role VARCHAR(60) NOT NULL, acces_global TINYINT(1) DEFAULT 0 NOT NULL, $commun, UNIQUE INDEX UNIQ_FONCTION_NOM (nom), UNIQUE INDEX UNIQ_FONCTION_ROLE (role), UNIQUE INDEX UNIQ_FONCTION_CODE (code), INDEX IDX_FONCTION_CREATEUR (created_by), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB");
        $this->addSql('ALTER TABLE fonction ADD CONSTRAINT FK_FONCTION_CREATEUR FOREIGN KEY (created_by) REFERENCES `user` (id)');

        $this->addSql("CREATE TABLE personnel (id INT AUTO_INCREMENT NOT NULL, fonction_id INT NOT NULL, ecole_id INT DEFAULT NULL, user_id INT DEFAULT NULL, matricule VARCHAR(30) NOT NULL, nom VARCHAR(50) NOT NULL, postnom VARCHAR(50) DEFAULT NULL, prenom VARCHAR(50) NOT NULL, sexe VARCHAR(1) DEFAULT NULL, telephone VARCHAR(20) DEFAULT NULL, email VARCHAR(100) DEFAULT NULL, $commun, UNIQUE INDEX UNIQ_PERSONNEL_MATRICULE (matricule), UNIQUE INDEX UNIQ_PERSONNEL_USER (user_id), UNIQUE INDEX UNIQ_PERSONNEL_CODE (code), INDEX IDX_PERSONNEL_FONCTION (fonction_id), INDEX IDX_PERSONNEL_ECOLE (ecole_id), INDEX IDX_PERSONNEL_CREATEUR (created_by), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB");
        $this->addSql('ALTER TABLE personnel ADD CONSTRAINT FK_PERSONNEL_FONCTION FOREIGN KEY (fonction_id) REFERENCES fonction (id)');
        $this->addSql('ALTER TABLE personnel ADD CONSTRAINT FK_PERSONNEL_ECOLE FOREIGN KEY (ecole_id) REFERENCES ecole (id)');
        $this->addSql('ALTER TABLE personnel ADD CONSTRAINT FK_PERSONNEL_USER FOREIGN KEY (user_id) REFERENCES `user` (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE personnel ADD CONSTRAINT FK_PERSONNEL_CREATEUR FOREIGN KEY (created_by) REFERENCES `user` (id)');

        foreach (['remuneration_personnel', 'paiement_personnel', 'depense'] as $table) {
            $this->addSql("ALTER TABLE $table ADD fiche_id INT DEFAULT NULL");
            $this->addSql("ALTER TABLE $table ADD CONSTRAINT FK_{$table}_FICHE FOREIGN KEY (fiche_id) REFERENCES personnel (id) ON DELETE SET NULL");
            $this->addSql("CREATE INDEX IDX_{$table}_FICHE ON $table (fiche_id)");
        }

        $fonctions = [
            ['Promoteur', 'ROLE_PROMOTEUR', 1],
            ['Superviseur', 'ROLE_SUPERVISEUR', 0],
            ['Caissier', 'ROLE_CAISSIER', 0],
            ['Préfet', 'ROLE_PREFET', 0],
            ['Directeur', 'ROLE_DIRECTEUR', 0],
            ['Enseignant', 'ROLE_ENSEIGNANT', 0],
            ['Disciplinaire', 'ROLE_DISCIPLINAIRE', 0],
            ['Sentinelle', 'ROLE_SENTINELLE', 0],
        ];
        foreach ($fonctions as [$nom, $role, $global]) {
            $this->addSql('INSERT INTO fonction (nom, role, acces_global, enabled, deleted, created_at) VALUES (?, ?, ?, 1, 0, NOW())', [$nom, $role, $global]);
        }
    }

    public function down(Schema $schema): void
    {
        foreach (['remuneration_personnel', 'paiement_personnel', 'depense'] as $table) {
            $this->addSql("ALTER TABLE $table DROP FOREIGN KEY FK_{$table}_FICHE");
            $this->addSql("DROP INDEX IDX_{$table}_FICHE ON $table");
            $this->addSql("ALTER TABLE $table DROP fiche_id");
        }
        $this->addSql('DROP TABLE personnel');
        $this->addSql('DROP TABLE fonction');
    }
}
