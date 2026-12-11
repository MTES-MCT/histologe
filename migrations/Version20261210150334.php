<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261210150334 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add description and additional_url columns to club_event';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE club_event ADD description VARCHAR(250) DEFAULT NULL, ADD additional_url VARCHAR(255) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE club_event DROP description, DROP additional_url');
    }
}
