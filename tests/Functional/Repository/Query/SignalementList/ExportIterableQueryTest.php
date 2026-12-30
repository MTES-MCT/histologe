<?php

namespace App\Tests\Functional\Repository\Query\SignalementList;

use App\Dto\SignalementExport;
use App\Entity\Enum\ProcedureCategory;
use App\Entity\Enum\ProcedureType;
use App\Entity\Signalement;
use App\Entity\SignalementProcedure;
use App\Entity\User;
use App\Repository\Query\SignalementList\ExportIterableQuery;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

class ExportIterableQueryTest extends KernelTestCase
{
    private EntityManagerInterface $entityManager;
    private ExportIterableQuery $exportIterableQuery;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->entityManager = self::getContainer()->get('doctrine.orm.entity_manager');
        $this->exportIterableQuery = self::getContainer()->get(ExportIterableQuery::class);
    }

    public function testStreamWithPhotosAndDocuments(): void
    {
        $user = $this->entityManager->getRepository(User::class)->findOneBy(['email' => 'admin-01@signal-logement.fr']);
        $selectedColumns = [
            'REFERENCE',
            'PHOTOS',
            'DOCUMENTS',
        ];

        $generator = $this->exportIterableQuery->stream($user, [], $selectedColumns);
        $results = iterator_to_array($generator);

        $this->assertNotEmpty($results);
        foreach ($results as $result) {
            $this->assertArrayHasKey('id', $result);
            $this->assertArrayHasKey('reference', $result);
            $this->assertArrayHasKey('photosName', $result);
            $this->assertArrayHasKey('documentsName', $result);
        }
    }

    public function testStreamWithProcedures(): void
    {
        $user = $this->entityManager->getRepository(User::class)->findOneBy(['email' => 'admin-01@signal-logement.fr']);
        /** @var Signalement $signalement */
        $signalement = $this->entityManager->getRepository(Signalement::class)->findOneBy(['reference' => '2024-12']);

        // Les fixtures ne contiennent que des procédures à engager : on ajoute une procédure retenue (fermeture)
        $signalementProcedure = (new SignalementProcedure())
            ->setSignalement($signalement)
            ->setProcedureType(ProcedureType::MISE_EN_SECURITE_PERIL)
            ->setProcedureCategory(ProcedureCategory::PROCEDURE_RETENUE);
        $this->entityManager->persist($signalementProcedure);
        $this->entityManager->flush();

        $selectedColumns = [
            'REFERENCE',
            'PROCEDURES_A_ENGAGER',
            'PROCEDURES_RETENUES',
        ];

        $generator = $this->exportIterableQuery->stream($user, [], $selectedColumns);
        $results = array_column(iterator_to_array($generator, false), null, 'id');

        $this->assertArrayHasKey($signalement->getId(), $results);
        $result = $results[$signalement->getId()];
        $this->assertEquals(
            implode(SignalementExport::SEPARATOR_GROUP_CONCAT, ['Non décence', 'Infraction RSHS/RSD', 'Insalubrité']),
            $result['proceduresAEngager']
        );
        $this->assertEquals('Mise en sécurité / Péril', $result['proceduresRetenues']);

        foreach ($results as $id => $otherResult) {
            if ($id !== $signalement->getId()) {
                $this->assertArrayNotHasKey('proceduresAEngager', $otherResult);
                $this->assertArrayNotHasKey('proceduresRetenues', $otherResult);
            }
        }
    }

    public function testStreamWithTiersDeclarantAndTiersAidantColumns(): void
    {
        $user = $this->entityManager->getRepository(User::class)->findOneBy(['email' => 'admin-01@signal-logement.fr']);
        $signalementRepository = $this->entityManager->getRepository(Signalement::class);

        /** @var Signalement $signalementTiersDeclarant */
        $signalementTiersDeclarant = $signalementRepository->findOneBy(['reference' => '2023-12']);
        $signalementTiersDeclarant
            ->setIsNotOccupant(true)
            ->setNomDeclarant('Durand')
            ->setPrenomDeclarant('Paul')
            ->setMailDeclarant('paul.durand@example.com')
            ->setMatriculeDeclarant('MAT-01')
            ->setStructureDeclarant('Mairie')
            ->setLienDeclarantOccupant('PRO');

        /** @var Signalement $signalementTiersAidant */
        $signalementTiersAidant = $signalementRepository->findOneBy(['reference' => '2024-12']);
        $signalementTiersAidant
            ->setIsNotOccupant(false)
            ->setNomDeclarant('Martin')
            ->setPrenomDeclarant('Claire')
            ->setMailDeclarant('claire.martin@example.com');
        $this->entityManager->flush();

        $selectedColumns = [
            'REFERENCE',
            'NOM_TIERS_DECLARANT',
            'MATRICULE_TIERS_DECLARANT',
            'EMAIL_TIERS_DECLARANT',
            'STRUCTURE_TIERS_DECLARANT',
            'LIEN_TIERS_DECLARANT',
            'NOM_TIERS_AIDANT',
            'PRENOM_TIERS_AIDANT',
            'EMAIL_TIERS_AIDANT',
        ];

        $generator = $this->exportIterableQuery->stream($user, [], $selectedColumns);
        $results = array_column(iterator_to_array($generator, false), null, 'id');

        $this->assertArrayHasKey($signalementTiersDeclarant->getId(), $results);
        $this->assertSame([
            'tiersDeclarantNom' => 'Durand',
            'tiersDeclarantMatricule' => 'MAT-01',
            'tiersDeclarantMail' => 'paul.durand@example.com',
            'tiersDeclarantStructure' => 'Mairie',
            'tiersDeclarantLien' => 'PRO',
            'tiersAidantNom' => null,
            'tiersAidantPrenom' => null,
            'tiersAidantMail' => null,
        ], $this->extractTiersValues($results[$signalementTiersDeclarant->getId()]));

        $this->assertArrayHasKey($signalementTiersAidant->getId(), $results);
        $this->assertSame([
            'tiersDeclarantNom' => null,
            'tiersDeclarantMatricule' => null,
            'tiersDeclarantMail' => null,
            'tiersDeclarantStructure' => null,
            'tiersDeclarantLien' => null,
            'tiersAidantNom' => 'Martin',
            'tiersAidantPrenom' => 'Claire',
            'tiersAidantMail' => 'claire.martin@example.com',
        ], $this->extractTiersValues($results[$signalementTiersAidant->getId()]));
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return array<string, mixed>
     */
    private function extractTiersValues(array $row): array
    {
        return array_intersect_key($row, array_flip([
            'tiersDeclarantNom',
            'tiersDeclarantMatricule',
            'tiersDeclarantMail',
            'tiersDeclarantStructure',
            'tiersDeclarantLien',
            'tiersAidantNom',
            'tiersAidantPrenom',
            'tiersAidantMail',
        ]));
    }
}
