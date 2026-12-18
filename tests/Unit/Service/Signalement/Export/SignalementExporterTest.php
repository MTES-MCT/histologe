<?php

namespace App\Tests\Unit\Service\Signalement\Export;

use App\Dto\SignalementExport;
use App\Entity\User;
use App\Manager\SignalementManager;
use App\Service\Signalement\Export\SignalementExporter;
use App\Service\Signalement\Export\SignalementExportHeader;
use App\Service\Signalement\Export\SignalementExportSelectableColumns;
use App\Tests\UserHelper;
use App\Utils\ExportFormat;
use OpenSpout\Reader\CSV\Options as CsvReaderOptions;
use OpenSpout\Reader\CSV\Reader as CsvReader;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class SignalementExporterTest extends TestCase
{
    use UserHelper;

    #[DataProvider('provideFileFormat')]
    public function testLoad(string $format): void
    {
        /** @var MockObject&SignalementManager */
        $signalementManager = $this->createMock(SignalementManager::class);
        $filters = [];
        $user = $this->getUserFromRole(User::ROLE_ADMIN);
        $selectedColumns = ['REFERENCE', 'CREATED_AT', 'STATUT'];

        $signalementExports = [
            new SignalementExport(reference: '2023-01', createdAt: '31/03/2023', statut: 'nouveau'),
            new SignalementExport(reference: '2023-02', createdAt: '31/03/2023', statut: 'nouveau'),
        ];

        $signalementManager->expects($this->once())
            ->method('findSignalementAffectationIterable')
            ->with($user, $filters, $selectedColumns)
            ->willReturn($this->getSignalementExportGenerator($signalementExports));

        $tmpFile = sys_get_temp_dir().'/export_test_'.uniqid().'.'.$format;

        $loader = new SignalementExporter($signalementManager);
        $loader->write($user, $format, $tmpFile, $filters, $selectedColumns);

        $rows = $this->readFile($tmpFile, $format);
        unlink($tmpFile);

        $this->assertEquals('Référence', $rows[0][0]);
        $this->assertEquals('Déposé le', $rows[0][1]);
        $this->assertEquals('2023-01', $rows[1][0]);

        if (ExportFormat::FORMAT_XLSX === $format) {
            $this->assertInstanceOf(\DateTimeInterface::class, $rows[1][1]);
        } else {
            $this->assertEquals('31/03/2023', $rows[1][1]);
        }
    }

    public static function provideFileFormat(): \Generator
    {
        yield 'export with xlsx' => [ExportFormat::FORMAT_XLSX];
        yield 'export with csv' => [ExportFormat::FORMAT_CSV];
    }

    #[DataProvider('provideFileFormat')]
    public function testLoadNeutralizesFormulas(string $format): void
    {
        /** @var MockObject&SignalementManager */
        $signalementManager = $this->createMock(SignalementManager::class);
        $user = $this->getUserFromRole(User::ROLE_ADMIN);
        $signalementManager->expects($this->once())->method('findSignalementAffectationIterable')
            ->willReturn($this->getSignalementExportGenerator([
                new SignalementExport(reference: '=HYPERLINK("http://evil.test","clic")'),
            ]));

        $tmpFile = sys_get_temp_dir().'/export_test_'.uniqid().'.'.$format;
        (new SignalementExporter($signalementManager))->write($user, $format, $tmpFile, [], ['REFERENCE']);

        $rows = $this->readFile($tmpFile, $format);
        if (ExportFormat::FORMAT_XLSX === $format) {
            $this->assertStringNotContainsString('<f>', (string) file_get_contents('zip://'.$tmpFile.'#xl/worksheets/sheet1.xml'));
            $expected = '=HYPERLINK("http://evil.test","clic")';
        } else {
            $expected = '\'=HYPERLINK("http://evil.test","clic")';
        }
        unlink($tmpFile);

        $this->assertSame($expected, $rows[1][0]);
    }

    public function testHeadersAreInSyncWithDtoAndSelectableColumns(): void
    {
        $headers = SignalementExportHeader::getHeaders();

        $this->assertCount(\count(get_object_vars(new SignalementExport())), $headers);
        foreach (SignalementExportSelectableColumns::getColumns() as $key => $column) {
            if ('GEOLOCALISATION' === $key) {
                $this->assertContains('Longitude', $headers);
                $this->assertContains('Latitude', $headers);
                continue;
            }
            $this->assertContains($column['name'], $headers, \sprintf('La colonne "%s" n\'a pas d\'en-tête correspondant.', $key));
        }
    }

    public function testLoadWithTiersDeclarantAndTiersAidantColumns(): void
    {
        /** @var MockObject&SignalementManager */
        $signalementManager = $this->createMock(SignalementManager::class);
        $user = $this->getUserFromRole(User::ROLE_ADMIN);
        $selectedColumns = ['REFERENCE', 'NOM_TIERS_DECLARANT', 'EMAIL_TIERS_DECLARANT', 'NOM_TIERS_AIDANT', 'PRENOM_TIERS_AIDANT', 'EMAIL_TIERS_AIDANT'];

        $signalementManager->expects($this->once())->method('findSignalementAffectationIterable')
            ->willReturn($this->getSignalementExportGenerator([
                new SignalementExport(
                    reference: '2023-01',
                    tiersDeclarantNom: 'Durand',
                    tiersDeclarantMail: 'durand@example.com',
                    tiersAidantNom: '-',
                    tiersAidantPrenom: '-',
                    tiersAidantMail: '-',
                ),
                new SignalementExport(
                    reference: '2023-02',
                    tiersDeclarantNom: '-',
                    tiersDeclarantMail: '-',
                    tiersAidantNom: 'Martin',
                    tiersAidantPrenom: 'Paul',
                    tiersAidantMail: 'martin@example.com',
                ),
            ]));

        $tmpFile = sys_get_temp_dir().'/export_test_'.uniqid().'.'.ExportFormat::FORMAT_CSV;
        (new SignalementExporter($signalementManager))->write($user, ExportFormat::FORMAT_CSV, $tmpFile, [], $selectedColumns);
        $rows = $this->readFile($tmpFile, ExportFormat::FORMAT_CSV);
        unlink($tmpFile);

        $this->assertSame(
            ['Référence', 'Nom tiers déclarant', 'E-mail tiers déclarant', 'Nom tiers aidant', 'Prénom tiers aidant', 'E-mail tiers aidant'],
            $rows[0]
        );
        $this->assertSame(['2023-01', 'Durand', 'durand@example.com', '-', '-', '-'], $rows[1]);
        $this->assertSame(['2023-02', '-', '-', 'Martin', 'Paul', 'martin@example.com'], $rows[2]);
    }

    /**
     * @return array<array<mixed>>
     */
    private function readFile(string $filePath, string $format): array
    {
        $rows = [];

        if (ExportFormat::FORMAT_CSV === $format) {
            $reader = new CsvReader(new CsvReaderOptions(FIELD_DELIMITER: ExportFormat::CSV_SEPARATOR));
        } else {
            $reader = new XlsxReader();
        }

        $reader->open($filePath);
        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $rowValues = [];
                foreach ($row->cells as $cell) {
                    $rowValues[] = $cell->getValue();
                }
                $rows[] = $rowValues;
            }
            break;
        }
        $reader->close();

        return $rows;
    }

    /**
     * @param array<SignalementExport> $signalements
     */
    private function getSignalementExportGenerator(array $signalements): \Generator
    {
        foreach ($signalements as $signalement) {
            yield $signalement;
        }
    }
}
