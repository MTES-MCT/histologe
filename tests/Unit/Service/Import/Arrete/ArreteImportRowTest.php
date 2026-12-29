<?php

namespace App\Tests\Unit\Service\Import\Arrete;

use App\Service\Import\Arrete\ArreteImportRow;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Validator\Validator\ValidatorInterface;

class ArreteImportRowTest extends KernelTestCase
{
    private const string EXPECTED_DATE_2026_01_01 = '2026-01-01 00:00:00';
    private ValidatorInterface $validator;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->validator = self::getContainer()->get(ValidatorInterface::class);
    }

    #[DataProvider('provideRowData')]
    public function testValidation(ArreteImportRow $row, int $expectedViolationCount, ?string $propertyPath = null): void
    {
        $violations = $this->validator->validate($row);
        $this->assertCount($expectedViolationCount, $violations);
        if ($expectedViolationCount > 0 && $propertyPath) {
            $this->assertEquals($propertyPath, $violations[0]->getPropertyPath());
        }
    }

    #[DataProvider('provideDateStrings')]
    public function testDateParsing(string $input, ?string $expectedDate): void
    {
        $row = new ArreteImportRow()
            ->setDateArrete($input)
            ->setDateArreteMainLevee($input);

        $this->assertSame($expectedDate, $row->getDateArrete()?->format('Y-m-d H:i:s'));
        $this->assertSame($expectedDate, $row->getDateArreteMainLevee()?->format('Y-m-d H:i:s'));
    }

    public static function provideDateStrings(): \Generator
    {
        yield '4-digit year' => ['01/01/2026', self::EXPECTED_DATE_2026_01_01];
        yield '2-digit year (20xx)' => ['01/01/26', self::EXPECTED_DATE_2026_01_01];
        yield '2-digit year (19xx)' => ['15/03/98', '1998-03-15 00:00:00'];
        yield 'Single-digit day and month' => ['1/2/26', '2026-02-01 00:00:00'];
        yield 'Surrounding spaces' => [' 01/01/26 ', self::EXPECTED_DATE_2026_01_01];
        yield 'Empty string' => ['', null];
        yield 'Invalid format' => ['2026-01-01', null];
        yield 'Not a date' => ['abc', null];
    }

    #[DataProvider('provideNumeroArrete')]
    public function testSetNumeroArrete(?string $input, ?string $expected): void
    {
        $row = new ArreteImportRow()->setNumeroArrete($input);

        $this->assertSame($expected, $row->getNumeroArrete());
    }

    public static function provideNumeroArrete(): \Generator
    {
        yield 'Numero' => ['AR-2024-001', 'AR-2024-001'];
        yield 'Surrounding spaces' => ['  AR-2024-001 ', 'AR-2024-001'];
        yield 'Empty string' => ['', null];
        yield 'Only spaces' => ['   ', null];
        yield 'Null' => [null, null];
    }

    public static function provideRowData(): \Generator
    {
        $tomorrow = new \DateTimeImmutable('+1 day')->format('d/m/Y');
        $today = new \DateTimeImmutable('today');

        yield 'Valid row' => [
            new ArreteImportRow()
                ->setDateArrete('01/01/2023')
                ->setDateArreteMainLevee('02/01/2023')
                ->setClassificationArrete('Insalubrité')
                ->setNumeroVoie('1')
                ->setNomVoie('Quai de la joliette')
                ->setCodePostal('13012')
                ->setCommune('Marseille')
                ->setIdentifiantParcellaire('123456'),
            0,
        ];

        yield 'Invalid dateArrete in future' => [
            new ArreteImportRow()
                ->setDateArrete($tomorrow)
                ->setClassificationArrete('Insalubrité')
                ->setNumeroVoie('12')
                ->setNomVoie('Rue Désirée Clary')
                ->setCodePostal('13002')
                ->setCommune('Marseille')
                ->setIdentifiantParcellaire('1234567'),
            1,
            'dateArrete',
        ];

        yield 'Invalid dateArreteMainLevee in future' => [
            new ArreteImportRow()
                ->setDateArrete('01/01/2020')
                ->setDateArreteMainLevee($tomorrow)
                ->setClassificationArrete('Insalubrité')
                ->setNomVoie('Square de la rouguière')
                ->setCodePostal('13011')
                ->setCommune('Marseille')
                ->setIdentifiantParcellaire('12345678'),
            1,
            'dateArreteMainLevee',
        ];

        yield 'Invalid classification' => [
            new ArreteImportRow()
                ->setDateArrete($today)
                ->setClassificationArrete('Classification Inconnue')
                ->setNumeroVoie('17')
                ->setNomVoie('Boulevard Michelet')
                ->setCodePostal('13008')
                ->setCommune('Marseille')
                ->setIdentifiantParcellaire('123456910'),
            1,
            'classificationArrete',
        ];

        yield 'Empty required fields' => [
            new ArreteImportRow(),
            6, // dateArrete, classificationArrete, nomVoie, codePostal, commune, identifiantParcellaire
        ];

        yield 'Invalid dateArreteMainLevee (before dateArrete)' => [
            new ArreteImportRow()
                ->setDateArrete('02/01/2023')
                ->setDateArreteMainLevee('01/01/2023')
                ->setClassificationArrete('Insalubrité')
                ->setNomVoie('Rue de la Paix')
                ->setCodePostal('75002')
                ->setCommune('Paris')
                ->setIdentifiantParcellaire('12345'),
            1,
            'dateArreteMainLevee',
        ];

        yield 'Invalid dateArreteMainLevee (same as dateArrete)' => [
            new ArreteImportRow()
                ->setDateArrete('01/01/2023')
                ->setDateArreteMainLevee('01/01/2023')
                ->setClassificationArrete('Insalubrité')
                ->setNomVoie('Rue de la Paix')
                ->setCodePostal('75002')
                ->setCommune('Paris')
                ->setIdentifiantParcellaire('12345'),
            1,
            'dateArreteMainLevee',
        ];

        yield 'Valid dateArreteMainLevee (after dateArrete)' => [
            new ArreteImportRow()
                ->setDateArrete('01/01/2023')
                ->setDateArreteMainLevee('02/01/2023')
                ->setClassificationArrete('Insalubrité')
                ->setNomVoie('Rue de la Paix')
                ->setCodePostal('75002')
                ->setCommune('Paris')
                ->setIdentifiantParcellaire('12345'),
            0,
        ];

        yield 'Valid row with 2-digit years' => [
            new ArreteImportRow()
                ->setDateArrete('01/01/23')
                ->setDateArreteMainLevee('02/01/23')
                ->setClassificationArrete('Insalubrité')
                ->setNomVoie('Rue de la Paix')
                ->setCodePostal('75002')
                ->setCommune('Paris')
                ->setIdentifiantParcellaire('12345'),
            0,
        ];

        yield 'Invalid dateArrete (before 1900)' => [
            new ArreteImportRow()
                ->setDateArrete('01/01/0026')
                ->setClassificationArrete('Insalubrité')
                ->setNomVoie('Rue de la Paix')
                ->setCodePostal('75002')
                ->setCommune('Paris')
                ->setIdentifiantParcellaire('12345'),
            1,
            'dateArrete',
        ];

        yield 'Invalid dateArreteMainLevee (before 1900)' => [
            new ArreteImportRow()
                ->setDateArrete('01/01/2020')
                ->setDateArreteMainLevee('01/01/0026')
                ->setClassificationArrete('Insalubrité')
                ->setNomVoie('Rue de la Paix')
                ->setCodePostal('75002')
                ->setCommune('Paris')
                ->setIdentifiantParcellaire('12345'),
            2, // before dateArrete and before 1900
            'dateArreteMainLevee',
        ];

        yield 'Invalid numeroArrete (too long)' => [
            new ArreteImportRow()
                ->setDateArrete('01/01/2023')
                ->setClassificationArrete('Insalubrité')
                ->setNomVoie('Rue de la Paix')
                ->setCodePostal('75002')
                ->setCommune('Paris')
                ->setIdentifiantParcellaire('12345')
                ->setNumeroArrete(str_repeat('A', 256)),
            1,
            'numeroArrete',
        ];

        yield 'Valid row with rnbId' => [
            new ArreteImportRow()
                ->setDateArrete('01/01/2023')
                ->setClassificationArrete('Insalubrité')
                ->setNomVoie('Rue de la Paix')
                ->setCodePostal('75002')
                ->setCommune('Paris')
                ->setIdentifiantParcellaire('12345')
                ->setRnbId('Y1QC6FM9XXGS'),
            0,
        ];
    }
}
