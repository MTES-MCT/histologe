<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261207150548 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create signalement_relance_state table';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE signalement_relance_state (id INT AUTO_INCREMENT NOT NULL, relance_context VARCHAR(255) NOT NULL, next_relance_type VARCHAR(255) NOT NULL, next_relance_at DATETIME DEFAULT NULL, last_relance_at DATETIME DEFAULT NULL, last_relance_type VARCHAR(255) DEFAULT NULL, signalement_id INT NOT NULL, INDEX idx_relance_state_context_type_at (relance_context, next_relance_type, next_relance_at), UNIQUE INDEX uniq_relance_state_signalement_context (signalement_id, relance_context), INDEX IDX_5BE1D9BB65C5E57E (signalement_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8');
        $this->addSql('ALTER TABLE signalement_relance_state ADD CONSTRAINT FK_5BE1D9BB65C5E57E FOREIGN KEY (signalement_id) REFERENCES signalement (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE signalement_relance_state ADD nb_relances INT DEFAULT 0 NOT NULL, ADD first_relance_at DATETIME DEFAULT NULL');
        $this->addSql('ALTER TABLE signalement_relance_state ADD created_at DATETIME DEFAULT NULL, ADD updated_at DATETIME DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE signalement_relance_state DROP FOREIGN KEY FK_5BE1D9BB65C5E57E');
        $this->addSql('DROP TABLE signalement_relance_state');
    }
}
