<?php

namespace App\Entity\Enum;

enum HealthCheckScope: string
{
    // Service propre à chaque conteneur (ex. : ClamAV).
    case LOCAL = 'LOCAL';
    // Service externe partagé entre les conteneurs.
    case REMOTE = 'REMOTE';
}
