<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261209152454 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Ajoute l\'attribut SRID 0 sur zone.area pour que MySQL puisse utiliser l\'index spatial idx_area_spatial';
    }

    public function up(Schema $schema): void
    {
        // Sans attribut SRID sur la colonne, MySQL 8 ignore l'index spatial.
        // Toutes les zones doivent déjà être en SRID 0, sinon l'ALTER échouerait.
        $zonesWithOtherSrid = (int) $this->connection->fetchOne('SELECT COUNT(*) FROM zone WHERE ST_SRID(area) <> 0');
        $this->abortIf(
            $zonesWithOtherSrid > 0,
            sprintf('%d zone(s) ont un SRID différent de 0 : à corriger avant de lancer la migration.', $zonesWithOtherSrid)
        );

        $this->addSql('ALTER TABLE zone DROP INDEX idx_area_spatial');
        $this->addSql('ALTER TABLE zone MODIFY area GEOMETRY NOT NULL SRID 0');
        $this->addSql('ALTER TABLE zone ADD SPATIAL INDEX idx_area_spatial (area)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE zone DROP INDEX idx_area_spatial');
        $this->addSql('ALTER TABLE zone MODIFY area GEOMETRY NOT NULL');
        $this->addSql('ALTER TABLE zone ADD SPATIAL INDEX idx_area_spatial (area)');
    }
}
