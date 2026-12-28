<?php

namespace App\Entity\Enum;

enum HealthCheckStatus: string
{
    case UP = 'UP';
    case DOWN = 'DOWN';
}
