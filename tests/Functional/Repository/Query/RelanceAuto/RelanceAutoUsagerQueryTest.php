<?php

namespace App\Tests\Functional\Repository\Query\RelanceAuto;

use App\Entity\Address;
use App\Entity\Enum\ProfileDeclarant;
use App\Entity\Enum\RelanceType;
use App\Entity\Enum\SignalementStatus;
use App\Entity\Signalement;
use App\Entity\SignalementRelanceState;
use App\Entity\Territory;
use App\Repository\Query\RelanceAuto\RelanceAutoUsagerQuery;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

class RelanceAutoUsagerQueryTest extends KernelTestCase
{
    private const string RELANCE_CHECK_DATE = '2030-06-15 12:00:00';
    private const string ONE_DAY_AGO = '-1 day';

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

    public function testSelectionIsIndependentForEachRelanceType(): void
    {
        $referenceAt = new \DateTimeImmutable(self::RELANCE_CHECK_DATE);
        $signalementIdsByType = [];

        foreach (RelanceType::cases() as $type) {
            $signalement = $this->createSignalement();
            $this->createState($signalement, $type, $referenceAt->modify(self::ONE_DAY_AGO));
            $signalementIdsByType[$type->value] = $this->signalementId($signalement);
        }

        foreach (RelanceType::cases() as $type) {
            self::assertSame(
                [$signalementIdsByType[$type->value]],
                $this->query()->findSignalementIdsToRelance($type, $referenceAt, 10),
            );
        }
    }

    public function testSelectionRequiresAnOverdueNonNullDeadlineAndAnExistingState(): void
    {
        $referenceAt = new \DateTimeImmutable(self::RELANCE_CHECK_DATE);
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
            $this->query()->findSignalementIdsToRelance(RelanceType::RELANCE_1, $referenceAt, 10),
        );
        self::assertNotNull($withoutStateSignalement->getId());
    }

    public function testSelectionExcludesEveryNonActiveStatus(): void
    {
        $referenceAt = new \DateTimeImmutable(self::RELANCE_CHECK_DATE);
        $activeSignalement = $this->createSignalement();
        $this->createState($activeSignalement, RelanceType::RELANCE_1, $referenceAt->modify(self::ONE_DAY_AGO));

        foreach (SignalementStatus::cases() as $status) {
            if (SignalementStatus::ACTIVE === $status) {
                continue;
            }

            $signalement = $this->createSignalement(status: $status);
            $this->createState($signalement, RelanceType::RELANCE_1, $referenceAt->modify(self::ONE_DAY_AGO));
        }

        self::assertSame(
            [$this->signalementId($activeSignalement)],
            $this->query()->findSignalementIdsToRelance(RelanceType::RELANCE_1, $referenceAt, 100),
        );
    }

    public function testSelectionRequiresExplicitlyNotImportedSignalements(): void
    {
        $referenceAt = new \DateTimeImmutable(self::RELANCE_CHECK_DATE);
        $notImportedSignalement = $this->createSignalement(isImported: false);
        $importedSignalement = $this->createSignalement(isImported: true);
        $unknownImportSignalement = $this->createSignalement(isImported: null);

        foreach ([$notImportedSignalement, $importedSignalement, $unknownImportSignalement] as $signalement) {
            $this->createState($signalement, RelanceType::RELANCE_1, $referenceAt->modify(self::ONE_DAY_AGO));
        }

        self::assertSame(
            [$this->signalementId($notImportedSignalement)],
            $this->query()->findSignalementIdsToRelance(RelanceType::RELANCE_1, $referenceAt, 10),
        );
    }

    public function testSelectionAcceptsFalseOrNullVacancyAndExcludesTrue(): void
    {
        $referenceAt = new \DateTimeImmutable(self::RELANCE_CHECK_DATE);
        $notVacantSignalement = $this->createSignalement(isLogementVacant: false);
        $unspecifiedVacancySignalement = $this->createSignalement(isLogementVacant: null);
        $vacantSignalement = $this->createSignalement(isLogementVacant: true);

        foreach ([$notVacantSignalement, $unspecifiedVacancySignalement, $vacantSignalement] as $signalement) {
            $this->createState($signalement, RelanceType::RELANCE_1, $referenceAt->modify(self::ONE_DAY_AGO));
        }

        self::assertSame(
            [$this->signalementId($notVacantSignalement), $this->signalementId($unspecifiedVacancySignalement)],
            $this->query()->findSignalementIdsToRelance(RelanceType::RELANCE_1, $referenceAt, 10),
        );
    }

    public function testSelectionAcceptsFalseOrNullAbandonRequestAndExcludesTrue(): void
    {
        $referenceAt = new \DateTimeImmutable(self::RELANCE_CHECK_DATE);
        $noAbandonRequestSignalement = $this->createSignalement(isUsagerAbandonProcedure: false);
        $unspecifiedAbandonRequestSignalement = $this->createSignalement(isUsagerAbandonProcedure: null);
        $abandonRequestSignalement = $this->createSignalement(isUsagerAbandonProcedure: true);

        foreach ([$noAbandonRequestSignalement, $unspecifiedAbandonRequestSignalement, $abandonRequestSignalement] as $signalement) {
            $this->createState($signalement, RelanceType::RELANCE_1, $referenceAt->modify(self::ONE_DAY_AGO));
        }

        self::assertSame(
            [$this->signalementId($noAbandonRequestSignalement), $this->signalementId($unspecifiedAbandonRequestSignalement)],
            $this->query()->findSignalementIdsToRelance(RelanceType::RELANCE_1, $referenceAt, 10),
        );
    }

    public function testSelectionAppliesLimitAndStableDeadlineThenIdOrderWithoutDuplicates(): void
    {
        $referenceAt = new \DateTimeImmutable(self::RELANCE_CHECK_DATE);
        $sameDeadlineAt = $referenceAt->modify('-2 hours');
        $firstWithSameDeadline = $this->createSignalement();
        $secondWithSameDeadline = $this->createSignalement();
        $earlierDeadline = $this->createSignalement();

        $this->createState($firstWithSameDeadline, RelanceType::RELANCE_LOOP, $sameDeadlineAt);
        $this->createState($secondWithSameDeadline, RelanceType::RELANCE_LOOP, $sameDeadlineAt);
        $this->createState($earlierDeadline, RelanceType::RELANCE_LOOP, $referenceAt->modify('-3 hours'));

        $allIds = $this->query()->findSignalementIdsToRelance(RelanceType::RELANCE_LOOP, $referenceAt, 10);
        self::assertSame([
            $this->signalementId($earlierDeadline),
            $this->signalementId($firstWithSameDeadline),
            $this->signalementId($secondWithSameDeadline),
        ], $allIds);
        self::assertCount(count(array_unique($allIds)), $allIds);
        self::assertSame(
            [$this->signalementId($earlierDeadline), $this->signalementId($firstWithSameDeadline)],
            $this->query()->findSignalementIdsToRelance(RelanceType::RELANCE_LOOP, $referenceAt, 2),
        );
    }

    public function testCompositeUniquenessAndSelectionExcludeOtherStoredContexts(): void
    {
        $referenceAt = new \DateTimeImmutable(self::RELANCE_CHECK_DATE);
        $withBothContexts = $this->createSignalement();
        $withOtherContextOnly = $this->createSignalement();
        $this->createState($withBothContexts, RelanceType::RELANCE_1, $referenceAt->modify(self::ONE_DAY_AGO));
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
            $selectedIds = $this->query()->findSignalementIdsToRelance(RelanceType::RELANCE_1, $referenceAt, 100);
            self::assertContains($this->signalementId($withBothContexts), $selectedIds);
            self::assertNotContains($this->signalementId($withOtherContextOnly), $selectedIds);
            self::assertSame(1, count(array_filter($selectedIds, fn (int $id) => $id === $this->signalementId($withBothContexts))));
        } finally {
            $connection->delete('signalement_relance_state', ['relance_context' => $otherContext]);
        }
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

    private function query(): RelanceAutoUsagerQuery
    {
        return new RelanceAutoUsagerQuery($this->entityManager);
    }
}
