<?php

namespace App\Tests\Functional\Repository;

use App\Entity\Address;
use App\Entity\Enum\ProfileDeclarant;
use App\Entity\Enum\RelanceType;
use App\Entity\Signalement;
use App\Entity\SignalementRelanceState;
use App\Entity\Territory;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

class SignalementRelanceStateRepositoryTest extends KernelTestCase
{
    private EntityManagerInterface $entityManager;

    protected function setUp(): void
    {
        $kernel = self::bootKernel();
        /** @var ManagerRegistry $doctrine */
        $doctrine = $kernel->getContainer()->get('doctrine');
        /** @var EntityManagerInterface $entityManager */
        $entityManager = $doctrine->getManager();
        $this->entityManager = $entityManager;
    }

    #[DataProvider('relanceTypes')]
    public function testPersistAndRetrieveState(RelanceType $type): void
    {
        $signalement = $this->createSignalement();
        $next = new \DateTimeImmutable('2026-03-20 12:30:00');
        $last = new \DateTimeImmutable('2026-02-18 10:15:00');
        $state = (new SignalementRelanceState($signalement, $type))
            ->setNextRelanceAt($next)
            ->setLastRelanceAt($last);
        $this->entityManager->persist($state);
        $this->entityManager->flush();
        $id = $state->getId();
        $signalementId = $signalement->getId();
        $this->entityManager->clear();

        $repository = $this->entityManager->getRepository(SignalementRelanceState::class);
        $retrieved = $repository->find($id);
        $this->assertInstanceOf(SignalementRelanceState::class, $retrieved);
        $this->assertSame($signalementId, $retrieved->getSignalement()->getId());
        $this->assertSame($type, $retrieved->getNextRelanceType());
        $this->assertEquals($next, $retrieved->getNextRelanceAt());
        $this->assertEquals($last, $retrieved->getLastRelanceAt());
        $this->assertSame($retrieved, $repository->findOneBy(['signalement' => $retrieved->getSignalement()]));
    }

    /** @return iterable<string, array{RelanceType}> */
    public static function relanceTypes(): iterable
    {
        foreach (RelanceType::cases() as $type) {
            yield $type->value => [$type];
        }
    }

    public function testPersistNullNextRelanceAt(): void
    {
        $state = new SignalementRelanceState($this->createSignalement(), RelanceType::RELANCE_LOOP);
        $state->setNextRelanceAt(null);
        $this->entityManager->persist($state);
        $this->entityManager->flush();
        $id = $state->getId();
        $this->entityManager->clear();

        $retrieved = $this->entityManager->getRepository(SignalementRelanceState::class)->find($id);
        $this->assertInstanceOf(SignalementRelanceState::class, $retrieved);
        $this->assertSame(RelanceType::RELANCE_LOOP, $retrieved->getNextRelanceType());
        $this->assertNull($retrieved->getNextRelanceAt());
        $this->assertNull($retrieved->getLastRelanceAt());
    }

    public function testSignalementIsUniqueEvenForDifferentTypes(): void
    {
        $signalement = $this->createSignalement();
        $this->entityManager->persist(new SignalementRelanceState($signalement, RelanceType::RELANCE_1));
        $this->entityManager->flush();

        $this->entityManager->persist(new SignalementRelanceState($signalement, RelanceType::RELANCE_2));
        $this->expectException(UniqueConstraintViolationException::class);
        $this->entityManager->flush();
    }

    public function testDeletingSignalementInSqlCascadesToState(): void
    {
        $signalement = $this->createSignalement();
        $state = new SignalementRelanceState($signalement, RelanceType::RELANCE_1);
        $this->entityManager->persist($state);
        $this->entityManager->flush();
        $signalementId = $signalement->getId();
        $stateId = $state->getId();
        $connection = $this->entityManager->getConnection();
        $this->entityManager->clear();

        $this->assertSame(1, $connection->executeStatement('DELETE FROM signalement WHERE id = ?', [$signalementId]));
        $this->assertFalse($connection->fetchOne('SELECT id FROM signalement_relance_state WHERE id = ?', [$stateId]));
        $this->assertNull($this->entityManager->getRepository(SignalementRelanceState::class)->find($stateId));
    }

    private function createSignalement(): Signalement
    {
        $territory = $this->entityManager->getRepository(Territory::class)->findOneBy(['zip' => '13']);
        $signalement = (new Signalement())
            ->setProfileDeclarant(ProfileDeclarant::LOCATAIRE)
            ->setIsCguAccepted(true);
        $address = new Address();
        $address->setStreet('1 rue de la paix');
        $address->setCity('Marseille');
        $address->setCityCode('13201');
        $address->setPostCode('13001');
        $address->setTerritory($territory);
        $signalement->setAddress($address);
        $this->entityManager->persist($territory);
        $this->entityManager->persist($address);
        $this->entityManager->persist($signalement);
        $this->entityManager->flush();

        return $signalement;
    }
}
