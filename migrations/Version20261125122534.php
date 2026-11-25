<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261125122534 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create signalement_relance_state table';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE signalement_relance_state (id INT AUTO_INCREMENT NOT NULL, next_relance_type VARCHAR(255) NOT NULL, next_relance_at DATETIME DEFAULT NULL, last_relance_at DATETIME DEFAULT NULL, signalement_id INT NOT NULL, UNIQUE INDEX UNIQ_5BE1D9BB65C5E57E (signalement_id), INDEX idx_relance_state_type_at (next_relance_type, next_relance_at), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8');
        $this->addSql('ALTER TABLE signalement_relance_state ADD CONSTRAINT FK_5BE1D9BB65C5E57E FOREIGN KEY (signalement_id) REFERENCES signalement (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE signalement_relance_state DROP FOREIGN KEY FK_5BE1D9BB65C5E57E');
        $this->addSql('DROP TABLE signalement_relance_state');
    }
}
