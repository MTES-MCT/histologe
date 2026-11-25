<?php

namespace App\Entity\Enum;

enum RelanceType: string
{
    case RELANCE_1 = 'RELANCE_1';
    case RELANCE_2 = 'RELANCE_2';
    case RELANCE_3 = 'RELANCE_3';
    case RELANCE_LOOP = 'RELANCE_LOOP';

    public function getDelayInDays(): int
    {
        return match ($this) {
            self::RELANCE_1 => 45,
            self::RELANCE_2, self::RELANCE_3 => 30,
            self::RELANCE_LOOP => 90,
        };
    }
}
