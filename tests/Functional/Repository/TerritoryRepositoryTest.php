<?php

namespace App\Tests\Functional\Repository;

use App\Entity\Bailleur;
use App\Entity\Signalement;
use App\Entity\Territory;
use App\Repository\BailleurRepository;
use App\Repository\TerritoryRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

class TerritoryRepositoryTest extends KernelTestCase
{
    public function testFindBySignalementsOfBailleur(): void
    {
        /** @var TerritoryRepository $territoryRepository */
        $territoryRepository = static::getContainer()->get(TerritoryRepository::class);
        /** @var BailleurRepository $bailleurRepository */
        $bailleurRepository = static::getContainer()->get(BailleurRepository::class);
        /** @var Bailleur $bailleur */
        $bailleur = $bailleurRepository->findOneBy(['name' => '13 HABITAT']);

        $territories = $territoryRepository->findBySignalementsOfBailleur($bailleur);

        $this->assertSame(['13'], array_map(static fn (Territory $territory) => $territory->getZip(), $territories));
    }

    public function testFindBySignalementsOfBailleurOnSeveralTerritories(): void
    {
        /** @var EntityManagerInterface $entityManager */
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        /** @var TerritoryRepository $territoryRepository */
        $territoryRepository = static::getContainer()->get(TerritoryRepository::class);
        /** @var BailleurRepository $bailleurRepository */
        $bailleurRepository = static::getContainer()->get(BailleurRepository::class);
        /** @var Bailleur $bailleur */
        $bailleur = $bailleurRepository->findOneBy(['name' => '13 HABITAT']);
        // Deux signalements du Gard rattachés au bailleur : le territoire ne doit apparaître qu'une fois
        /** @var array<int, Signalement> $signalements */
        $signalements = $entityManager->createQueryBuilder()
            ->select('s')
            ->from(Signalement::class, 's')
            ->innerJoin('s.address', 'a')
            ->innerJoin('a.territory', 't')
            ->where('t.zip = :zip')
            ->setParameter('zip', '30')
            ->setMaxResults(2)
            ->getQuery()
            ->getResult();
        $this->assertCount(2, $signalements);
        foreach ($signalements as $signalement) {
            $signalement->setBailleur($bailleur);
        }
        $entityManager->flush();

        $territories = $territoryRepository->findBySignalementsOfBailleur($bailleur);

        $this->assertSame(['13', '30'], array_map(static fn (Territory $territory) => $territory->getZip(), $territories));
    }

    public function testFindBySignalementsOfBailleurWithoutSignalement(): void
    {
        /** @var TerritoryRepository $territoryRepository */
        $territoryRepository = static::getContainer()->get(TerritoryRepository::class);
        /** @var BailleurRepository $bailleurRepository */
        $bailleurRepository = static::getContainer()->get(BailleurRepository::class);
        /** @var Bailleur $bailleur */
        $bailleur = $bailleurRepository->findOneBy(['name' => '3F SUD SA HLM']);

        $this->assertSame([], $territoryRepository->findBySignalementsOfBailleur($bailleur));
    }
}
