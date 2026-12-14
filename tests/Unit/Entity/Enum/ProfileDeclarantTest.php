<?php

namespace App\Tests\Unit\Entity\Enum;

use App\Entity\Enum\ProfileDeclarant;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ProfileDeclarantTest extends TestCase
{
    public function testGetListWithGroup(): void
    {
        $list = ProfileDeclarant::getListWithGroup();

        $this->assertCount(9, $list);
    }

    #[DataProvider('provideIsTiers')]
    public function testIsTiers(ProfileDeclarant $profileDeclarant, bool $expected): void
    {
        $this->assertSame($expected, $profileDeclarant->isTiers());
    }

    public static function provideIsTiers(): \Generator
    {
        yield 'Tiers particulier' => [ProfileDeclarant::TIERS_PARTICULIER, true];
        yield 'Tiers pro' => [ProfileDeclarant::TIERS_PRO, true];
        yield 'Service de secours' => [ProfileDeclarant::SERVICE_SECOURS, true];
        yield 'Bailleur' => [ProfileDeclarant::BAILLEUR, true];
        yield 'Locataire' => [ProfileDeclarant::LOCATAIRE, false];
        yield 'Bailleur occupant' => [ProfileDeclarant::BAILLEUR_OCCUPANT, false];
    }
}
