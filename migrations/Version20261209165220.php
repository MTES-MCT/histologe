<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261209165220 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create suivi_view table';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE suivi_view (id INT AUTO_INCREMENT NOT NULL, usager TINYINT NOT NULL, created_at DATETIME NOT NULL, suivi_id INT NOT NULL, user_id INT NOT NULL, INDEX IDX_4EDDFCEC7FEA59C0 (suivi_id), INDEX IDX_4EDDFCECA76ED395 (user_id), UNIQUE INDEX unique_suivi_user_usager (suivi_id, user_id, usager), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE suivi_view ADD CONSTRAINT FK_4EDDFCEC7FEA59C0 FOREIGN KEY (suivi_id) REFERENCES suivi (id)');
        $this->addSql('ALTER TABLE suivi_view ADD CONSTRAINT FK_4EDDFCECA76ED395 FOREIGN KEY (user_id) REFERENCES `user` (id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE suivi_view DROP FOREIGN KEY FK_4EDDFCEC7FEA59C0');
        $this->addSql('ALTER TABLE suivi_view DROP FOREIGN KEY FK_4EDDFCECA76ED395');
        $this->addSql('DROP TABLE suivi_view');
    }
}
