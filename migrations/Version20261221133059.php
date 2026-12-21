<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261221133059 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'migrate Suivi originalData to metaData';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE suivi CHANGE original_data meta_data JSON DEFAULT NULL');
        $this->addSql(<<<'SQL'
            UPDATE suivi
            SET meta_data = CASE
                WHEN category = 'ADD_OR_EDIT_PROCEDURE_ENGAGEE' THEN JSON_OBJECT(
                    'esabora_original_data', NULL,
                    'commentaire_procedure_engagee', JSON_EXTRACT(meta_data, '$.commentaire')
                )
                ELSE JSON_OBJECT(
                    'esabora_original_data', meta_data,
                    'commentaire_procedure_engagee', NULL
                )
            END
            WHERE meta_data IS NOT NULL
            SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            UPDATE suivi
            SET meta_data = CASE
                WHEN category = 'ADD_OR_EDIT_PROCEDURE_ENGAGEE' THEN JSON_OBJECT(
                    'commentaire', JSON_EXTRACT(meta_data, '$.commentaire_procedure_engagee')
                )
                ELSE JSON_EXTRACT(meta_data, '$.esabora_original_data')
            END
            WHERE meta_data IS NOT NULL
            SQL);
        $this->addSql('ALTER TABLE suivi CHANGE meta_data original_data JSON DEFAULT NULL');
    }
}
