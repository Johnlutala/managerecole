<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261229120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Ajoute le suivi journalier des cours et la présence des agents.';
    }

    public function up(Schema $schema): void
    {
        $duplicateAgents = (int) $this->connection->fetchOne(
            'SELECT COUNT(*) FROM (
                SELECT agent.id, p.date
                FROM presence_personnel p
                INNER JOIN personnel agent ON agent.user_id = p.personnel_id
                WHERE p.professeur_id IS NULL
                GROUP BY agent.id, p.date
                HAVING COUNT(*) > 1
            ) duplicates'
        );
        $this->abortIf($duplicateAgents > 0, 'Des agents ont plusieurs présences pour une même date; rapprochez ces lignes avant la migration.');

        $this->addSql('ALTER TABLE presence_personnel ADD agent_id INT DEFAULT NULL');
        $this->addSql('UPDATE presence_personnel p INNER JOIN personnel agent ON agent.user_id = p.personnel_id SET p.agent_id = agent.id WHERE p.professeur_id IS NULL');
        $this->addSql('CREATE INDEX IDX_PP_AGENT ON presence_personnel (agent_id)');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_PP_AGENT_DATE ON presence_personnel (agent_id, date)');
        $this->addSql('ALTER TABLE presence_personnel ADD CONSTRAINT FK_PP_AGENT FOREIGN KEY (agent_id) REFERENCES personnel (id) ON DELETE CASCADE');

        $this->addSql('CREATE TABLE controle_cours (
            id INT AUTO_INCREMENT NOT NULL,
            creneau_id INT NOT NULL,
            created_by INT DEFAULT NULL,
            date DATE NOT NULL,
            statut VARCHAR(20) DEFAULT NULL,
            heure_debut_reelle TIME DEFAULT NULL,
            heure_fin_reelle TIME DEFAULT NULL,
            observation LONGTEXT DEFAULT NULL,
            code VARCHAR(50) DEFAULT NULL,
            enabled TINYINT(1) DEFAULT NULL,
            deleted TINYINT(1) DEFAULT NULL,
            created_at DATETIME DEFAULT NULL,
            updated_at DATETIME DEFAULT NULL,
            INDEX IDX_CONTROLE_COURS_CRENEAU (creneau_id),
            INDEX IDX_CONTROLE_COURS_CREATED_BY (created_by),
            UNIQUE INDEX UNIQ_CONTROLE_COURS_CRENEAU_DATE (creneau_id, date),
            UNIQUE INDEX UNIQ_CONTROLE_COURS_CODE (code),
            PRIMARY KEY(id)
        ) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE controle_cours
            ADD CONSTRAINT FK_CONTROLE_COURS_CRENEAU FOREIGN KEY (creneau_id) REFERENCES creneau_horaire (id) ON DELETE CASCADE,
            ADD CONSTRAINT FK_CONTROLE_COURS_CREATED_BY FOREIGN KEY (created_by) REFERENCES `user` (id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE controle_cours');
        $this->addSql('ALTER TABLE presence_personnel DROP FOREIGN KEY FK_PP_AGENT');
        $this->addSql('DROP INDEX UNIQ_PP_AGENT_DATE ON presence_personnel');
        $this->addSql('DROP INDEX IDX_PP_AGENT ON presence_personnel');
        $this->addSql('ALTER TABLE presence_personnel DROP agent_id');
    }
}
