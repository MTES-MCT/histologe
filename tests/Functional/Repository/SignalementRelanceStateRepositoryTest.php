<?php

namespace App\Tests\Functional\Repository;

use App\Entity\Address;
use App\Entity\Enum\ProfileDeclarant;
use App\Entity\Enum\RelanceContext;
use App\Entity\Enum\RelanceType;
use App\Entity\Enum\SignalementStatus;
use App\Entity\Signalement;
use App\Entity\SignalementRelanceState;
use App\Entity\Territory;
use App\Repository\SignalementRelanceStateRepository;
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
            ->setLastRelanceAt($last)
            ->setLastRelanceType($type);
        $this->entityManager->persist($state);
        $this->entityManager->flush();
        $id = $state->getId();
        $signalementId = $signalement->getId();
        $this->entityManager->clear();

        $repository = $this->entityManager->getRepository(SignalementRelanceState::class);
        $retrieved = $repository->find($id);
        $this->assertInstanceOf(SignalementRelanceState::class, $retrieved);
        $this->assertSame($signalementId, $retrieved->getSignalement()->getId());
        $this->assertSame(RelanceContext::FEEDBACK_USAGER, $retrieved->getRelanceContext());
        $this->assertSame($type, $retrieved->getNextRelanceType());
        $this->assertSame($type, $retrieved->getLastRelanceType());
        $this->assertEquals($next, $retrieved->getNextRelanceAt());
        $this->assertEquals($last, $retrieved->getLastRelanceAt());
        $this->assertSame($retrieved, $repository->findOneBy(['signalement' => $retrieved->getSignalement(), 'relanceContext' => RelanceContext::FEEDBACK_USAGER]));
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
        $this->assertNull($retrieved->getLastRelanceType());
    }

    public function testSelectionIsIndependentForEachRelanceType(): void
    {
        $referenceAt = new \DateTimeImmutable('2030-06-15 12:00:00');
        $signalementIdsByType = [];

        foreach (RelanceType::cases() as $type) {
            $signalement = $this->createSignalement();
            $this->createState($signalement, $type, $referenceAt->modify('-1 day'));
            $signalementIdsByType[$type->value] = $this->signalementId($signalement);
        }

        foreach (RelanceType::cases() as $type) {
            self::assertSame(
                [$signalementIdsByType[$type->value]],
                $this->repository()->findSignalementIdsToRelance($type, $referenceAt, 10),
            );
        }
    }

    public function testSelectionRequiresAnOverdueNonNullDeadlineAndAnExistingState(): void
    {
        $referenceAt = new \DateTimeImmutable('2030-06-15 12:00:00');
        $overdueSignalement = $this->createSignalement();
        $futureSignalement = $this->createSignalement();
        $dueNowSignalement = $this->createSignalement();
        $unscheduledSignalement = $this->createSignalement();
        $withoutStateSignalement = $this->createSignalement();

        $this->createState($overdueSignalement, RelanceType::RELANCE_1, $referenceAt->modify('-1 second'));
        $this->createState($futureSignalement, RelanceType::RELANCE_1, $referenceAt->modify('+1 second'));
        $this->createState($dueNowSignalement, RelanceType::RELANCE_1, $referenceAt);
        $this->createState($unscheduledSignalement, RelanceType::RELANCE_1, null);

        self::assertSame(
            [$this->signalementId($overdueSignalement)],
            $this->repository()->findSignalementIdsToRelance(RelanceType::RELANCE_1, $referenceAt, 10),
        );
        self::assertNotNull($withoutStateSignalement->getId());
    }

    public function testSelectionExcludesEveryNonActiveStatus(): void
    {
        $referenceAt = new \DateTimeImmutable('2030-06-15 12:00:00');
        $activeSignalement = $this->createSignalement();
        $this->createState($activeSignalement, RelanceType::RELANCE_1, $referenceAt->modify('-1 day'));

        foreach (SignalementStatus::cases() as $status) {
            if (SignalementStatus::ACTIVE === $status) {
                continue;
            }

            $signalement = $this->createSignalement(status: $status);
            $this->createState($signalement, RelanceType::RELANCE_1, $referenceAt->modify('-1 day'));
        }

        self::assertSame(
            [$this->signalementId($activeSignalement)],
            $this->repository()->findSignalementIdsToRelance(RelanceType::RELANCE_1, $referenceAt, 100),
        );
    }

    public function testSelectionRequiresExplicitlyNotImportedSignalements(): void
    {
        $referenceAt = new \DateTimeImmutable('2030-06-15 12:00:00');
        $notImportedSignalement = $this->createSignalement(isImported: false);
        $importedSignalement = $this->createSignalement(isImported: true);
        $unknownImportSignalement = $this->createSignalement(isImported: null);

        foreach ([$notImportedSignalement, $importedSignalement, $unknownImportSignalement] as $signalement) {
            $this->createState($signalement, RelanceType::RELANCE_1, $referenceAt->modify('-1 day'));
        }

        self::assertSame(
            [$this->signalementId($notImportedSignalement)],
            $this->repository()->findSignalementIdsToRelance(RelanceType::RELANCE_1, $referenceAt, 10),
        );
    }

    public function testSelectionAcceptsFalseOrNullVacancyAndExcludesTrue(): void
    {
        $referenceAt = new \DateTimeImmutable('2030-06-15 12:00:00');
        $notVacantSignalement = $this->createSignalement(isLogementVacant: false);
        $unspecifiedVacancySignalement = $this->createSignalement(isLogementVacant: null);
        $vacantSignalement = $this->createSignalement(isLogementVacant: true);

        foreach ([$notVacantSignalement, $unspecifiedVacancySignalement, $vacantSignalement] as $signalement) {
            $this->createState($signalement, RelanceType::RELANCE_1, $referenceAt->modify('-1 day'));
        }

        self::assertSame(
            [$this->signalementId($notVacantSignalement), $this->signalementId($unspecifiedVacancySignalement)],
            $this->repository()->findSignalementIdsToRelance(RelanceType::RELANCE_1, $referenceAt, 10),
        );
    }

    public function testSelectionAcceptsFalseOrNullAbandonRequestAndExcludesTrue(): void
    {
        $referenceAt = new \DateTimeImmutable('2030-06-15 12:00:00');
        $noAbandonRequestSignalement = $this->createSignalement(isUsagerAbandonProcedure: false);
        $unspecifiedAbandonRequestSignalement = $this->createSignalement(isUsagerAbandonProcedure: null);
        $abandonRequestSignalement = $this->createSignalement(isUsagerAbandonProcedure: true);

        foreach ([$noAbandonRequestSignalement, $unspecifiedAbandonRequestSignalement, $abandonRequestSignalement] as $signalement) {
            $this->createState($signalement, RelanceType::RELANCE_1, $referenceAt->modify('-1 day'));
        }

        self::assertSame(
            [$this->signalementId($noAbandonRequestSignalement), $this->signalementId($unspecifiedAbandonRequestSignalement)],
            $this->repository()->findSignalementIdsToRelance(RelanceType::RELANCE_1, $referenceAt, 10),
        );
    }

    public function testSelectionAppliesLimitAndStableDeadlineThenIdOrderWithoutDuplicates(): void
    {
        $referenceAt = new \DateTimeImmutable('2030-06-15 12:00:00');
        $sameDeadlineAt = $referenceAt->modify('-2 hours');
        $firstWithSameDeadline = $this->createSignalement();
        $secondWithSameDeadline = $this->createSignalement();
        $earlierDeadline = $this->createSignalement();

        $this->createState($firstWithSameDeadline, RelanceType::RELANCE_LOOP, $sameDeadlineAt);
        $this->createState($secondWithSameDeadline, RelanceType::RELANCE_LOOP, $sameDeadlineAt);
        $this->createState($earlierDeadline, RelanceType::RELANCE_LOOP, $referenceAt->modify('-3 hours'));

        $allIds = $this->repository()->findSignalementIdsToRelance(RelanceType::RELANCE_LOOP, $referenceAt, 10);
        self::assertSame([
            $this->signalementId($earlierDeadline),
            $this->signalementId($firstWithSameDeadline),
            $this->signalementId($secondWithSameDeadline),
        ], $allIds);
        self::assertCount(count(array_unique($allIds)), $allIds);
        self::assertSame(
            [$this->signalementId($earlierDeadline), $this->signalementId($firstWithSameDeadline)],
            $this->repository()->findSignalementIdsToRelance(RelanceType::RELANCE_LOOP, $referenceAt, 2),
        );
    }

    public function testSignalementAndContextAreUniqueEvenForDifferentTypes(): void
    {
        $signalement = $this->createSignalement();
        $this->entityManager->persist(new SignalementRelanceState($signalement, RelanceType::RELANCE_1));
        $this->entityManager->flush();

        $this->entityManager->persist(new SignalementRelanceState($signalement, RelanceType::RELANCE_2));
        $this->expectException(UniqueConstraintViolationException::class);
        $this->entityManager->flush();
    }

    public function testCompositeUniquenessAndSelectionExcludeOtherStoredContexts(): void
    {
        $referenceAt = new \DateTimeImmutable('2030-06-15 12:00:00');
        $withBothContexts = $this->createSignalement();
        $withOtherContextOnly = $this->createSignalement();
        $this->createState($withBothContexts, RelanceType::RELANCE_1, $referenceAt->modify('-1 day'));
        $connection = $this->entityManager->getConnection();
        $otherContext = '__test_non_hydratable__';

        try {
            foreach ([$withBothContexts, $withOtherContextOnly] as $signalement) {
                $connection->insert('signalement_relance_state', [
                    'signalement_id' => $this->signalementId($signalement),
                    'relance_context' => $otherContext,
                    'next_relance_type' => RelanceType::RELANCE_1->value,
                    'next_relance_at' => '2030-06-14 12:00:00',
                ]);
            }

            self::assertSame(2, (int) $connection->fetchOne('SELECT COUNT(*) FROM signalement_relance_state WHERE signalement_id = ?', [$this->signalementId($withBothContexts)]));
            $selectedIds = $this->repository()->findSignalementIdsToRelance(RelanceType::RELANCE_1, $referenceAt, 100);
            self::assertContains($this->signalementId($withBothContexts), $selectedIds);
            self::assertNotContains($this->signalementId($withOtherContextOnly), $selectedIds);
            self::assertSame(1, count(array_filter($selectedIds, fn (int $id) => $id === $this->signalementId($withBothContexts))));
        } finally {
            $connection->delete('signalement_relance_state', ['relance_context' => $otherContext]);
        }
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

    private function createSignalement(
        SignalementStatus $status = SignalementStatus::ACTIVE,
        ?bool $isImported = false,
        ?bool $isLogementVacant = null,
        ?bool $isUsagerAbandonProcedure = null,
    ): Signalement {
        $territory = $this->entityManager->getRepository(Territory::class)->findOneBy(['zip' => '13']);
        $signalement = (new Signalement())
            ->setProfileDeclarant(ProfileDeclarant::LOCATAIRE)
            ->setIsCguAccepted(true)
            ->setStatut($status)
            ->setIsImported($isImported)
            ->setIsLogementVacant($isLogementVacant)
            ->setIsUsagerAbandonProcedure($isUsagerAbandonProcedure);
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

    private function createState(
        Signalement $signalement,
        RelanceType $type,
        ?\DateTimeImmutable $nextRelanceAt,
    ): SignalementRelanceState {
        $state = (new SignalementRelanceState($signalement, $type))->setNextRelanceAt($nextRelanceAt);
        $this->entityManager->persist($state);
        $this->entityManager->flush();

        return $state;
    }

    private function signalementId(Signalement $signalement): int
    {
        return $signalement->getId() ?? throw new \LogicException('The signalement must be persisted.');
    }

    private function repository(): SignalementRelanceStateRepository
    {
        /** @var SignalementRelanceStateRepository $repository */
        $repository = $this->entityManager->getRepository(SignalementRelanceState::class);

        return $repository;
    }
}
