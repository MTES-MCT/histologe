<?php

namespace App\Tests\Functional\Service\Signalement\DesordreTraitement;

use App\Entity\DesordrePrecision;
use App\Exception\Signalement\InvalidDesordreValue;
use App\Repository\DesordrePrecisionRepository;
use App\Service\Signalement\DesordreTraitement\DesordreLogementHumidite;
use App\Service\Signalement\DesordreTraitement\DesordreTraitementOuiNon;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

class DesordreLogementHumiditeTest extends KernelTestCase
{
    private DesordreTraitementOuiNon $desordreTraitementOuiNon;
    private EntityManagerInterface $entityManager;

    protected function setUp(): void
    {
        $kernel = self::bootKernel();
        /** @var ManagerRegistry $doctrine */
        $doctrine = $kernel->getContainer()->get('doctrine');

        /** @var EntityManagerInterface $entityManager */
        $entityManager = $doctrine->getManager();

        $this->entityManager = $entityManager;
        $this->desordreTraitementOuiNon = static::getContainer()->get(DesordreTraitementOuiNon::class);
    }

    public function testFindDesordresPrecisionsBy(): void
    {
        /** @var DesordrePrecisionRepository $desordrePrecisionRepository */
        $desordrePrecisionRepository = $this->entityManager->getRepository(DesordrePrecision::class);

        $payload = json_decode(
            (string) file_get_contents(__DIR__.'../../../../../../src/DataFixtures/Files/signalement_draft_payload/locataire_all_in.json'),
            true
        );

        /** @var array<DesordrePrecision> $precisions */
        $precisions = (new DesordreLogementHumidite($desordrePrecisionRepository, $this->desordreTraitementOuiNon))->findDesordresPrecisionsBy(
            $payload,
            'desordres_logement_humidite_piece_a_vivre'
        );

        $this->assertEquals(3, \count($precisions));

        /** @var DesordrePrecision $precision */
        $precision = $precisions[0];
        $this->assertEquals(
            'desordres_logement_humidite_piece_a_vivre_details_machine_non',
            $precision->getDesordrePrecisionSlug()
        );
        $precision = $precisions[1];
        $this->assertEquals(
            'desordres_logement_humidite_piece_a_vivre_details_fuite_non',
            $precision->getDesordrePrecisionSlug()
        );
        $precision = $precisions[2];
        $this->assertEquals(
            'desordres_logement_humidite_piece_a_vivre_details_moisissure_apres_nettoyage_oui',
            $precision->getDesordrePrecisionSlug()
        );
    }

    public function testFindDesordresPrecisionsByWithNoAnswer(): void
    {
        /** @var DesordrePrecisionRepository $desordrePrecisionRepository */
        $desordrePrecisionRepository = $this->entityManager->getRepository(DesordrePrecision::class);

        /** @var array<DesordrePrecision> $precisions */
        $precisions = (new DesordreLogementHumidite($desordrePrecisionRepository, $this->desordreTraitementOuiNon))->findDesordresPrecisionsBy(
            ['desordres_logement_humidite_tout_details_machine' => ''],
            'desordres_logement_humidite_tout'
        );

        $this->assertCount(1, $precisions);
        $this->assertEquals(
            'desordres_logement_humidite_tout_details_machine_nsp',
            $precisions[0]->getDesordrePrecisionSlug()
        );
    }

    public function testFindDesordresPrecisionsByWithTranslatedValue(): void
    {
        /** @var DesordrePrecisionRepository $desordrePrecisionRepository */
        $desordrePrecisionRepository = $this->entityManager->getRepository(DesordrePrecision::class);

        $this->expectException(InvalidDesordreValue::class);
        $this->expectExceptionMessage('Valeur inattendue pour desordres_logement_humidite_tout_details_machine : "No."');

        (new DesordreLogementHumidite($desordrePrecisionRepository, $this->desordreTraitementOuiNon))->findDesordresPrecisionsBy(
            ['desordres_logement_humidite_tout_details_machine' => 'No.'],
            'desordres_logement_humidite_tout'
        );
    }
}
