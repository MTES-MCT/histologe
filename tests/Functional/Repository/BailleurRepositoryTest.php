<?php

namespace App\Tests\Functional\Repository;

use App\Entity\Bailleur;
use App\Repository\BailleurRepository;
use App\Repository\TerritoryRepository;
use Doctrine\ORM\PersistentCollection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

class BailleurRepositoryTest extends KernelTestCase
{
    public function testFindOneBailleur(): void
    {
        /** @var TerritoryRepository $territoryRepository */
        $territoryRepository = static::getContainer()->get(TerritoryRepository::class);
        $territory = $territoryRepository->findOneBy(['zip' => '13']);
        /** @var BailleurRepository $bailleurRepository */
        $bailleurRepository = static::getContainer()->get(BailleurRepository::class);

        $bailleur = $bailleurRepository->findOneBailleurBy(
            name: '13 HABITAT',
            territory: $territory,
            bailleurSanitized: true
        );

        $this->assertEquals('13 HABITAT', $bailleur?->getName());
    }

    public function testFindOneBailleurRadie(): void
    {
        /** @var TerritoryRepository $territoryRepository */
        $territoryRepository = static::getContainer()->get(TerritoryRepository::class);
        $territory = $territoryRepository->findOneBy(['zip' => '13']);
        /** @var BailleurRepository $bailleurRepository */
        $bailleurRepository = static::getContainer()->get(BailleurRepository::class);

        $bailleur = $bailleurRepository->findOneBailleurBy(
            name: 'S.A. REGIONALE DE L\'HABITAT',
            territory: $territory,
            bailleurSanitized: true
        );

        $this->assertEquals("[Radié(e)] S.A. REGIONALE DE L'HABITAT", $bailleur?->getName());
    }

    public function testGetTransferTargetsQueryBuilder(): void
    {
        /** @var TerritoryRepository $territoryRepository */
        $territoryRepository = static::getContainer()->get(TerritoryRepository::class);
        $territory13 = $territoryRepository->findOneBy(['zip' => '13']);
        $territory30 = $territoryRepository->findOneBy(['zip' => '30']);
        /** @var BailleurRepository $bailleurRepository */
        $bailleurRepository = static::getContainer()->get(BailleurRepository::class);
        /** @var Bailleur $excludedBailleur */
        $excludedBailleur = $bailleurRepository->findOneBy(['name' => '13 HABITAT']);

        /** @var array<int, Bailleur> $bailleurs */
        $bailleurs = $bailleurRepository->getTransferTargetsQueryBuilder([$territory13], $excludedBailleur)->getQuery()->getResult();
        $names = array_map(static fn (Bailleur $bailleur) => $bailleur->getName(), $bailleurs);

        $this->assertContains('3F SUD SA HLM', $names);
        $this->assertNotContains('13 HABITAT', $names, 'Le bailleur exclu ne doit pas être retourné.');
        $this->assertNotContains('Douarnenez Habitat', $names, 'Seuls les bailleurs des territoires demandés sont retournés.');
        foreach ($bailleurs as $bailleur) {
            $this->assertStringStartsNotWith(Bailleur::BAILLEUR_RADIE, $bailleur->getName());
            $bailleurTerritories = $bailleur->getBailleurTerritories();
            $this->assertInstanceOf(PersistentCollection::class, $bailleurTerritories);
            $this->assertTrue($bailleurTerritories->isInitialized(), 'Les territoires des bailleurs doivent être chargés par la requête.');
        }
        $sortedNames = $names;
        sort($sortedNames);
        $this->assertSame($sortedNames, $names);

        /** @var array<int, Bailleur> $bailleurs */
        $bailleurs = $bailleurRepository->getTransferTargetsQueryBuilder([$territory13, $territory30], $excludedBailleur)->getQuery()->getResult();
        $names = array_map(static fn (Bailleur $bailleur) => $bailleur->getName(), $bailleurs);
        $this->assertContains('3F SUD SA HLM', $names);
        $this->assertContains('Douarnenez Habitat', $names);
    }
}
