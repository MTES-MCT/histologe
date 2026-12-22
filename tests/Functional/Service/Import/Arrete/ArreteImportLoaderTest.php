<?php

namespace App\Tests\Functional\Service\Import\Arrete;

use App\Entity\User;
use App\Service\Gouv\Ban\AddressService;
use App\Service\Import\Arrete\ArreteImportLoader;
use App\Service\Import\Arrete\ArreteImportRow;
use App\Tests\Fake\AddressServiceFake;
use App\Tests\FixturesHelper;
use LongitudeOne\Spatial\Exception\InvalidValueException;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

class ArreteImportLoaderTest extends WebTestCase
{
    use FixturesHelper;

    private const string ADMIN_EMAIL = 'admin-01@signal-logement.fr';
    private const string ERROR_ALREADY_IMPORTED = 'a déjà été importé';
    private const string ERROR_CANNOT_BE_IMPORTED = 'ne peut pas être importé';

    private ArreteImportLoader $arreteImportLoader;

    protected function setUp(): void
    {
        self::bootKernel();
        $container = self::getContainer();
        $container->set(AddressService::class, new AddressServiceFake());

        $this->arreteImportLoader = $container->get(ArreteImportLoader::class);
    }

    public function testValidate(): void
    {
        $filepath = __DIR__.'/../../../../files/arrete_import_test.csv';

        [$errors, $validRows] = $this->arreteImportLoader->validate($filepath, $this->getUserByEmail());
        $this->assertCount(4, $errors);
        $this->assertStringContainsString('1 ligne présentent une erreur de format', $errors[0]);
        $this->assertStringContainsString('ligne 6', $errors[0]);
        $this->assertEquals('Ligne 6 : Le nom de la voie est obligatoire.', $errors[1]);
        $this->assertEquals('Ligne 6 : Le code postal est obligatoire.', $errors[2]);
        $this->assertEquals('Ligne 6 : La commune est obligatoire.', $errors[3]);

        $this->assertCount(3, $validRows, 'Il devrait y avoir 3 lignes valides.');

        $row1 = $validRows[0];
        $this->assertEquals('8', $row1->getNumeroVoie());
        $this->assertEquals('Rue de la tourmentinerie', $row1->getNomVoie());
        $this->assertEquals('44850', $row1->getCodePostal());

        $row2 = $validRows[1];
        $this->assertEquals('10', $row2->getNumeroVoie());
        $this->assertEquals('Rue de la Paix', $row2->getNomVoie());
        $this->assertEquals('75002', $row2->getCodePostal());

        $row3 = $validRows[2];
        $this->assertEquals('8', $row3->getNumeroVoie());
        $this->assertEquals('Rue de la tourmentinerie', $row3->getNomVoie());
        $this->assertEquals('44850', $row3->getCodePostal());
        $this->assertNotNull($row3->getDateArreteMainLevee());
    }

    public function testValidateWithoutInstructionLine(): void
    {
        $tmpFile = tempnam(sys_get_temp_dir(), 'arrete_line1_');
        $content = "date arrêté,classification arrêté,date arrêté main levée,numéro de voie,nom de la voie,code postal,commune,dénomination syndic,identifiant parcellaire\n"
            ."01/01/2023,Insalubrité,,8,Rue de la tourmentinerie,44850,Saint-Mars-du-Désert,,12345\n"
            ."01/01/2023,Insalubrité,,,,,,,NON_VIDE\n";
        file_put_contents($tmpFile, $content);

        [$errors, $validRows] = $this->arreteImportLoader->validate($tmpFile, $this->getUserByEmail());
        unlink($tmpFile);

        $this->assertCount(4, $errors);
        $this->assertStringContainsString('1 ligne présentent une erreur de format', $errors[0]);
        $this->assertStringContainsString('ligne 3', $errors[0]);
        $this->assertEquals('Ligne 3 : Le nom de la voie est obligatoire.', $errors[1]);
        $this->assertEquals('Ligne 3 : Le code postal est obligatoire.', $errors[2]);
        $this->assertEquals('Ligne 3 : La commune est obligatoire.', $errors[3]);

        $this->assertCount(1, $validRows);
        $this->assertEquals('8', $validRows[0]->getNumeroVoie());
    }

    /**
     * @throws InvalidValueException
     */
    public function testLoad(): void
    {
        $validRows = [
            new ArreteImportRow()
                ->setNumeroVoie('5')
                ->setNomVoie('Rue Basse')
                ->setCodePostal('44350')
                ->setCommune('Guérande')
                ->setIdentifiantParcellaire('ID-PARCELLE-001')
                ->setClassificationArrete('Impropre')
                ->setDateArrete(new \DateTimeImmutable('2024-01-01')),
            new ArreteImportRow()
                ->setNumeroVoie('151')
                ->setNomVoie('Avenue du Pont Trinquat')
                ->setCodePostal('34070')
                ->setCommune('Montpellier')
                ->setIdentifiantParcellaire('ID-PARCELLE-002')
                ->setClassificationArrete('Insalubrité & Saturnisme')
                ->setDateArrete(new \DateTimeImmutable('2024-02-01')),
        ];

        $arretes = $this->arreteImportLoader->load($validRows, $this->getUserByEmail());
        $metadata = $this->arreteImportLoader->getMetadata();

        $this->assertCount(2, $arretes);
        $this->assertEquals(2, $metadata['countSuccess']);
    }

    /**
     * @throws InvalidValueException
     */
    public function testLoadWithExistingArrete(): void
    {
        $validRows = [
            // Cet arrêté existe déjà dans Arrete.yml
            new ArreteImportRow()
                ->setNumeroVoie('5')
                ->setNomVoie('Rue basse')
                ->setCodePostal('30360')
                ->setCommune('Vézénobres')
                ->setIdentifiantParcellaire('123456789')
                ->setClassificationArrete('Usage non approprié')
                ->setDateArrete(new \DateTimeImmutable('2025-04-13')),
            // Nouveau
            $this->createRowRueDesireeClary(),
        ];

        $arretes = $this->arreteImportLoader->load($validRows, $this->getUserByEmail());

        $metadata = $this->arreteImportLoader->getMetadata();
        $this->assertCount(1, $arretes);
        $this->assertEquals(1, $metadata['countSuccess']);
        $this->assertCount(1, $metadata['errors']);
        $this->assertStringContainsString(self::ERROR_ALREADY_IMPORTED, $metadata['errors'][0]);
    }

    /**
     * @throws InvalidValueException
     */
    public function testLoadWithAdminTerritoryInvalidTerritory(): void
    {
        $validRows = [
            // Cet arrêté est au 30360 Vézénobres (Territoire 30)
            new ArreteImportRow()
                ->setNumeroVoie('5')
                ->setNomVoie('Rue basse')
                ->setCodePostal('30360')
                ->setCommune('Vézénobres')
                ->setIdentifiantParcellaire('ID-PARCELLE-TEST-TERRITORY')
                ->setClassificationArrete('Usage non approprié')
                ->setDateArrete(new \DateTimeImmutable('2025-04-13')),
        ];

        $arretes = $this->arreteImportLoader->load($validRows, $this->getUserByEmail('admin-territoire-13-01@signal-logement.fr'));
        $metadata = $this->arreteImportLoader->getMetadata();

        $this->assertCount(0, $arretes);
        $this->assertEquals(0, $metadata['countSuccess']);
        $this->assertCount(1, $metadata['errors']);
        $this->assertStringContainsString(self::ERROR_CANNOT_BE_IMPORTED, $metadata['errors'][0]);
        $this->assertStringContainsString('5 Rue basse 30360 Vézénobres', $metadata['errors'][0]);
    }

    /**
     * @throws InvalidValueException
     */
    public function testLoadWithDuplicateData(): void
    {
        $arretes = $this->arreteImportLoader->load(
            [$this->createRowRueDesireeClary(), $this->createRowRueDesireeClary()],
            $this->getUserByEmail()
        );

        $metadata = $this->arreteImportLoader->getMetadata();
        $this->assertCount(1, $arretes);
        $this->assertEquals(1, $metadata['countSuccess']);
        $this->assertCount(1, $metadata['errors']);
        $this->assertStringContainsString(self::ERROR_ALREADY_IMPORTED, $metadata['errors'][0]);
    }

    /**
     * @throws InvalidValueException
     */
    public function testLoadWithSameAddressAndDifferentNumeroArrete(): void
    {
        $validRows = [
            $this->createRowRueDesireeClary()->setNumeroArrete('AR-2024-001'),
            $this->createRowRueDesireeClary()->setNumeroArrete('AR-2024-002'),
        ];

        $arretes = $this->arreteImportLoader->load($validRows, $this->getUserByEmail());

        $metadata = $this->arreteImportLoader->getMetadata();
        $this->assertCount(2, $arretes);
        $this->assertEquals(2, $metadata['countSuccess']);
        $this->assertEmpty($metadata['errors']);
        $this->assertEquals('AR-2024-001', $arretes[0]->getAdditionalInformation()['arrete_numero']);
        $this->assertEquals('AR-2024-002', $arretes[1]->getAdditionalInformation()['arrete_numero']);
    }

    /**
     * @throws InvalidValueException
     */
    public function testLoadWithNumeroArreteWhenSameArreteWithoutNumeroExists(): void
    {
        $validRows = [
            $this->createRowRueDesireeClary(),
            $this->createRowRueDesireeClary()->setNumeroArrete('AR-2024-001'),
            $this->createRowRueDesireeClary(),
        ];

        $arretes = $this->arreteImportLoader->load($validRows, $this->getUserByEmail());

        $metadata = $this->arreteImportLoader->getMetadata();
        $this->assertCount(2, $arretes);
        $this->assertEquals(2, $metadata['countSuccess']);
        $this->assertArrayNotHasKey('arrete_numero', $arretes[0]->getAdditionalInformation());
        $this->assertEquals('AR-2024-001', $arretes[1]->getAdditionalInformation()['arrete_numero']);
        // Re-importing the same arrêté without numero is still rejected
        $this->assertCount(1, $metadata['errors']);
        $this->assertStringContainsString(self::ERROR_ALREADY_IMPORTED, $metadata['errors'][0]);
    }

    /**
     * @throws InvalidValueException
     */
    public function testLoadWithSameAddressAndSameNumeroArrete(): void
    {
        $validRows = [
            $this->createRowRueDesireeClary()->setNumeroArrete('AR-2024-001'),
            $this->createRowRueDesireeClary()->setNumeroArrete('AR-2024-001'),
        ];

        $arretes = $this->arreteImportLoader->load($validRows, $this->getUserByEmail());

        $metadata = $this->arreteImportLoader->getMetadata();
        $this->assertCount(1, $arretes);
        $this->assertEquals(1, $metadata['countSuccess']);
        $this->assertCount(1, $metadata['errors']);
        $this->assertStringContainsString('n°AR-2024-001', $metadata['errors'][0]);
        $this->assertStringContainsString(self::ERROR_ALREADY_IMPORTED, $metadata['errors'][0]);
    }

    /**
     * @throws InvalidValueException
     */
    public function testLoadWithInvalidAddress(): void
    {
        $validRows = [
            $this->createRowRueDesireeClary()
                ->setNumeroVoie('1343')
                ->setNomVoie('Rue Désirée Doué'),
        ];

        $arretes = $this->arreteImportLoader->load($validRows, $this->getUserByEmail());

        $metadata = $this->arreteImportLoader->getMetadata();
        $this->assertCount(0, $arretes);
        $this->assertEquals(0, $metadata['countSuccess']);
        $this->assertCount(1, $metadata['errors']);
        $this->assertStringContainsString(self::ERROR_CANNOT_BE_IMPORTED, $metadata['errors'][0]);
    }

    /**
     * @throws InvalidValueException
     */
    public function testLoadWithLowBanScoreAndRnbId(): void
    {
        $validRows = [
            new ArreteImportRow()
                ->setNomVoie('Chemin du grand méchant loup')
                ->setCodePostal('30360')
                ->setCommune('Vézénobres')
                ->setIdentifiantParcellaire('ID-PARCELLE-RNB-1')
                ->setClassificationArrete('Insalubrité')
                ->setDateArrete(new \DateTimeImmutable('2024-03-01'))
                ->setRnbId('Y1QC6FM9XXGS'),
        ];

        $arretes = $this->arreteImportLoader->load($validRows, $this->getUserByEmail());

        $metadata = $this->arreteImportLoader->getMetadata();
        $this->assertCount(1, $arretes);
        $this->assertEquals(1, $metadata['countSuccess']);
    }

    /**
     * @throws InvalidValueException
     */
    public function testLoadWithValidationErrorAndCustomLineNumber(): void
    {
        $invalidRow = new ArreteImportRow()
            ->setLineNumber(15)
            ->setNumeroVoie('10')
            ->setNomVoie('Rue de Paris')
            ->setCodePostal('75001')
            ->setCommune('Paris')
            ->setIdentifiantParcellaire('12345678')
            ->setClassificationArrete('Classification Inexistante')
            ->setDateArrete(new \DateTimeImmutable('2024-03-01'));

        $arretes = $this->arreteImportLoader->load([$invalidRow], $this->getUserByEmail());

        $metadata = $this->arreteImportLoader->getMetadata();
        $this->assertCount(0, $arretes);
        $this->assertEquals(0, $metadata['countSuccess']);
        $this->assertCount(1, $metadata['errors']);
        $this->assertStringContainsString('Ligne 15 : classificationArrete - La classification de l\'arrêté est invalide.', $metadata['errors'][0]);
    }

    private function getUserByEmail(string $email = self::ADMIN_EMAIL): User
    {
        return self::getContainer()->get('doctrine.orm.entity_manager')
            ->getRepository(User::class)
            ->findOneBy(['email' => $email]);
    }

    private function createRowRueDesireeClary(): ArreteImportRow
    {
        return new ArreteImportRow()
            ->setNumeroVoie('29')
            ->setNomVoie('Rue Désirée Clary')
            ->setCodePostal('13002')
            ->setCommune('Marseille')
            ->setIdentifiantParcellaire('12345678')
            ->setClassificationArrete('Mise en sécurité procédure urgente')
            ->setDateArrete(new \DateTimeImmutable('2024-03-01'));
    }
}
