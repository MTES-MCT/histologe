<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261214115735 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create health_check_result table';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE health_check_result (id INT AUTO_INCREMENT NOT NULL, service VARCHAR(255) NOT NULL, scope VARCHAR(255) NOT NULL, status VARCHAR(255) NOT NULL, version VARCHAR(255) DEFAULT NULL, container VARCHAR(255) NOT NULL, duration_ms INT NOT NULL, created_at DATETIME NOT NULL, message LONGTEXT DEFAULT NULL, PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE health_check_result');
    }
}
