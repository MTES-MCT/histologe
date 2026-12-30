<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261218100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Initialize is_not_occupant from profile_declarant for signalement where is_not_occupant IS NULL';
    }

    public function up(Schema $schema): void
    {
        $baseWhere = 'WHERE is_not_occupant IS NULL AND profile_declarant IS NOT NULL';
        $this->addSql('UPDATE signalement SET is_not_occupant = 1 '.$baseWhere.' AND profile_declarant IN (\'TIERS_PARTICULIER\', \'TIERS_PRO\', \'SERVICE_SECOURS\', \'BAILLEUR\')');
        $this->addSql('UPDATE signalement SET is_not_occupant = 0 '.$baseWhere.' AND profile_declarant IN (\'LOCATAIRE\', \'BAILLEUR_OCCUPANT\')');
    }

    public function down(Schema $schema): void
    {
    }
}
