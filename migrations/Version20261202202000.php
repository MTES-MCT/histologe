<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261202202000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Allow a relance state per context and store the last relance type';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("ALTER TABLE signalement_relance_state ADD relance_context VARCHAR(255) NOT NULL DEFAULT 'FEEDBACK_USAGER', ADD last_relance_type VARCHAR(255) DEFAULT NULL");
        $this->addSql('CREATE UNIQUE INDEX uniq_relance_state_signalement_context ON signalement_relance_state (signalement_id, relance_context)');
        $this->addSql('CREATE INDEX idx_relance_state_context_type_at ON signalement_relance_state (relance_context, next_relance_type, next_relance_at)');
        $this->addSql('DROP INDEX UNIQ_5BE1D9BB65C5E57E ON signalement_relance_state');
        $this->addSql('DROP INDEX idx_relance_state_type_at ON signalement_relance_state');
        $this->addSql('ALTER TABLE signalement_relance_state ALTER relance_context DROP DEFAULT');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('CREATE UNIQUE INDEX UNIQ_5BE1D9BB65C5E57E ON signalement_relance_state (signalement_id)');
        $this->addSql('CREATE INDEX idx_relance_state_type_at ON signalement_relance_state (next_relance_type, next_relance_at)');
        $this->addSql('DROP INDEX uniq_relance_state_signalement_context ON signalement_relance_state');
        $this->addSql('DROP INDEX idx_relance_state_context_type_at ON signalement_relance_state');
        $this->addSql('ALTER TABLE signalement_relance_state DROP relance_context, DROP last_relance_type');
    }
}
