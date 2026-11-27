<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261127120724 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE message_parent ADD lu_par_parent TINYINT(1) DEFAULT 0 NOT NULL');
        $this->addSql('ALTER TABLE message_parent RENAME INDEX idx_message_parent_ecole TO IDX_AA9FD4077EF1B1E');
        $this->addSql('ALTER TABLE message_parent RENAME INDEX idx_message_parent_expediteur TO IDX_AA9FD4010335F61');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE message_parent DROP lu_par_parent');
        $this->addSql('ALTER TABLE message_parent RENAME INDEX idx_aa9fd4077ef1b1e TO idx_message_parent_ecole');
        $this->addSql('ALTER TABLE message_parent RENAME INDEX idx_aa9fd4010335f61 TO idx_message_parent_expediteur');
    }
}
