<?php

namespace App\Tests\Unit\Entity\Enum;

use App\Entity\Enum\RelanceType;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class RelanceTypeTest extends TestCase
{
    #[DataProvider('provideRelanceTypes')]
    public function testDelay(RelanceType $type, int $delay): void
    {
        $this->assertSame($delay, $type->getDelayInDays());
    }

    public static function provideRelanceTypes(): \Generator
    {
        yield 'première relance' => [RelanceType::RELANCE_1, 45];
        yield 'deuxième relance' => [RelanceType::RELANCE_2, 30];
        yield 'troisième relance' => [RelanceType::RELANCE_3, 30];
        yield 'boucle' => [RelanceType::RELANCE_LOOP, 90];
    }
}
