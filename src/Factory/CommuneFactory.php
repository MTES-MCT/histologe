<?php

namespace App\Factory;

use App\Entity\Commune;
use App\Entity\Territory;

class CommuneFactory
{
    public function __construct()
    {
    }

    public function createInstanceFrom(
        Territory $territory,
        string $nom,
        string $codePostal,
        string $codeInsee,
        bool $isZonePermisLouer = false,
    ): Commune {
        return (new Commune())
            ->setTerritory($territory)
            ->setNom($nom)
            ->setCodePostal($codePostal)
            ->setCodeInsee($codeInsee)
            ->setIsZonePermisLouer($isZonePermisLouer);
    }
}
