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

    public static function relanceTypeLabel(RelanceType $type): string
    {
        return match ($type) {
            RelanceType::RELANCE_1 => 'Première relance',
            RelanceType::RELANCE_2 => 'Deuxième relance',
            RelanceType::RELANCE_3 => 'Troisième relance',
            RelanceType::RELANCE_LOOP => 'Relance en boucle',
        };
    }

    /** @return array<string, string> */
    public static function lastRelanceTypeChoices(): array
    {
        $choices = ['Jamais relancés' => 'never'];
        foreach (RelanceType::cases() as $type) {
            $choices[self::relanceTypeLabel($type)] = $type->value;
        }

        return $choices;
    }
}
