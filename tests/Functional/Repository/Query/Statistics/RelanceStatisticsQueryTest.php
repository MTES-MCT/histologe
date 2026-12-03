<?php

namespace App\Tests\Functional\Repository\Query\Statistics;

use App\Dto\RelanceStatisticsFilters;
use App\Entity\Address;
use App\Entity\Enum\ProfileDeclarant;
use App\Entity\Enum\RelanceType;
use App\Entity\Enum\SignalementStatus;
use App\Entity\Signalement;
use App\Entity\SignalementRelanceState;
use App\Entity\Territory;
use App\Repository\Query\Statistics\RelanceStatisticsListQuery;
use App\Repository\Query\Statistics\RelanceStatisticsQuery;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

class RelanceStatisticsQueryTest extends KernelTestCase
{
    private EntityManagerInterface $entityManager;

    private Connection $connection;

    private RelanceStatisticsQuery $query;

    private RelanceStatisticsListQuery $listQuery;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $this->connection = $this->entityManager->getConnection();
        $this->connection->beginTransaction();
        $this->query = new RelanceStatisticsQuery($this->connection);
        $this->listQuery = new RelanceStatisticsListQuery($this->connection);
    }

    protected function tearDown(): void
    {
        if ($this->connection->isTransactionActive()) {
            $this->connection->rollBack();
        }

        $this->entityManager->clear();
        parent::tearDown();
    }

    public function testAggregatesKpisTypeDistributionAndNonOverlappingDelayBuckets(): void
    {
        $referenceAt = new \DateTimeImmutable('2026-07-01 12:00:00');
        $eligibleDates = [
            $referenceAt->modify('-6 days'),
            $referenceAt->modify('-7 days'),
            $referenceAt->modify('-30 days'),
            $referenceAt->modify('-31 days'),
            $referenceAt->modify('-90 days'),
            $referenceAt->modify('-91 days'),
            $referenceAt->modify('-180 days'),
            $referenceAt->modify('-181 days'),
            $referenceAt->modify('-365 days'),
            $referenceAt->modify('-366 days'),
            $referenceAt->modify('-1 hour'),
        ];
        foreach ($eligibleDates as $index => $nextRelanceAt) {
            $this->createState(
                $this->createSignalement(),
                RelanceType::cases()[$index % count(RelanceType::cases())],
                $nextRelanceAt,
                $referenceAt->modify('-40 days'),
                RelanceType::RELANCE_1,
            );
        }

        $this->createState($this->createSignalement(), RelanceType::RELANCE_2, $referenceAt);
        $this->createState($this->createSignalement(), RelanceType::RELANCE_3, $referenceAt->modify('+1 day'));
        $this->createState($this->createSignalement(), RelanceType::RELANCE_LOOP, null);

        foreach ([
            [SignalementStatus::CLOSED, false, null, null],
            [SignalementStatus::ACTIVE, true, null, null],
            [SignalementStatus::ACTIVE, null, null, null],
            [SignalementStatus::ACTIVE, false, true, null],
            [SignalementStatus::ACTIVE, false, null, true],
        ] as [$status, $isImported, $isVacant, $hasAbandon]) {
            $this->createState(
                $this->createSignalement($status, $isImported, $isVacant, $hasAbandon),
                RelanceType::RELANCE_3,
                $referenceAt->modify('-10 days'),
            );
        }

        $statistics = $this->query->getStatistics(new RelanceStatisticsFilters(), $referenceAt);

        self::assertSame(19, $statistics['tracked']);
        self::assertSame(11, $statistics['toSend']);
        self::assertSame(2, $statistics['upcoming']);
        self::assertSame(5, $statistics['overdueIneligible']);
        self::assertSame(1, $statistics['undefinedDeadline']);
        self::assertSame(1347 / 11, $statistics['averageDelayDays']);
        self::assertSame([
            'under7' => 2,
            'days7to30' => 2,
            'days31to90' => 2,
            'days91to180' => 2,
            'days181to365' => 2,
            'over365' => 1,
        ], $statistics['delayBuckets']);

        $upcomingFilters = new RelanceStatisticsFilters();
        $upcomingFilters->deadlineStatus = 'upcoming';
        self::assertSame(2, $this->query->getStatistics($upcomingFilters, $referenceAt)['tracked']);

        $undefinedFilters = new RelanceStatisticsFilters();
        $undefinedFilters->deadlineStatus = 'undefined';
        self::assertSame(1, $this->query->getStatistics($undefinedFilters, $referenceAt)['tracked']);

        $overdueFilters = new RelanceStatisticsFilters();
        $overdueFilters->deadlineStatus = 'overdue';
        self::assertSame(16, $this->query->getStatistics($overdueFilters, $referenceAt)['tracked']);

        $typeTotals = array_sum(array_column($statistics['byType'], 'total'));
        $typeToSend = array_sum(array_column($statistics['byType'], 'toSend'));
        self::assertSame($statistics['tracked'], $typeTotals);
        self::assertSame($statistics['toSend'], $typeToSend);
    }

    public function testAppliesRemainingFiltersAndAlwaysUsesTheUserFeedbackContext(): void
    {
        $referenceAt = new \DateTimeImmutable('2026-07-01 12:00:00');
        $territory = $this->territory();
        $anotherTerritory = $this->createTerritory('Relance test territoire');
        $included = $this->createSignalement(SignalementStatus::ACTIVE, false, null, null, $territory);
        $this->createState(
            $included,
            RelanceType::RELANCE_2,
            new \DateTimeImmutable('2026-06-30 11:00:00'),
            new \DateTimeImmutable('2026-06-20 09:00:00'),
            RelanceType::RELANCE_1,
        );
        $excludedByTerritory = $this->createSignalement(SignalementStatus::ACTIVE, false, null, null, $anotherTerritory);
        $this->createState(
            $excludedByTerritory,
            RelanceType::RELANCE_2,
            new \DateTimeImmutable('2026-06-30 11:00:00'),
            new \DateTimeImmutable('2026-06-20 09:00:00'),
            RelanceType::RELANCE_1,
        );
        $this->insertStateForOtherContext($included);

        $filters = new RelanceStatisticsFilters();
        $filters->territory = $territory;
        $filters->nextRelanceType = RelanceType::RELANCE_2;
        $filters->lastRelanceType = RelanceType::RELANCE_1->value;
        $filters->deadlineStatus = 'overdue';
        $filters->eligibility = 'eligible';

        $statistics = $this->query->getStatistics($filters, $referenceAt);

        self::assertSame(1, $statistics['tracked']);
        self::assertSame(1, $statistics['toSend']);
        self::assertSame(1, $statistics['byType'][RelanceType::RELANCE_2->value]['total']);
        self::assertSame(0, $statistics['overdueIneligible']);
    }

    public function testEligibilityFilterHandlesNullValuesAndReturnsNoDataForUnmatchedFilters(): void
    {
        $referenceAt = new \DateTimeImmutable('2026-07-01 12:00:00');
        $this->createState(
            $this->createSignalement(SignalementStatus::ACTIVE, false, null, null),
            RelanceType::RELANCE_1,
            $referenceAt->modify('-1 day'),
        );
        $this->createState(
            $this->createSignalement(SignalementStatus::ACTIVE, null, null, null),
            RelanceType::RELANCE_1,
            $referenceAt->modify('-1 day'),
        );
        $this->createState(
            $this->createSignalement(SignalementStatus::ACTIVE, false, null, null),
            RelanceType::RELANCE_1,
            $referenceAt->modify('-1 day'),
            $referenceAt->modify('-20 days'),
        );

        $eligibleFilters = new RelanceStatisticsFilters();
        $eligibleFilters->eligibility = 'eligible';
        $eligible = $this->query->getStatistics($eligibleFilters, $referenceAt);
        self::assertSame(2, $eligible['tracked']);
        self::assertSame(2, $eligible['toSend']);

        $ineligibleFilters = new RelanceStatisticsFilters();
        $ineligibleFilters->eligibility = 'ineligible';
        $ineligible = $this->query->getStatistics($ineligibleFilters, $referenceAt);
        self::assertSame(1, $ineligible['tracked']);
        self::assertSame(1, $ineligible['overdueIneligible']);

        $neverRelancedFilters = new RelanceStatisticsFilters();
        $neverRelancedFilters->lastRelanceType = 'never';
        $neverRelanced = $this->query->getStatistics($neverRelancedFilters, $referenceAt);
        self::assertSame(2, $neverRelanced['tracked']);

        $emptyFilters = new RelanceStatisticsFilters();
        $emptyFilters->nextRelanceType = RelanceType::RELANCE_LOOP;
        $empty = $this->query->getStatistics($emptyFilters, $referenceAt);
        self::assertSame(0, $empty['tracked']);
        self::assertSame(0, $empty['toSend']);
        self::assertNull($empty['averageDelayDays']);
        self::assertSame(0, array_sum($empty['delayBuckets']));
    }

    public function testListQueryPaginatesSortsNullDeadlinesLastAndAppliesKpiFilters(): void
    {
        $referenceAt = new \DateTimeImmutable('2026-07-01 12:00:00');
        $territory = $this->createTerritory('Territoire liste relances');

        $oldest = $this->createSignalementForList($territory, 'RELANCE-LIST-001');
        $this->createState($oldest, RelanceType::RELANCE_1, $referenceAt->modify('-20 days'));
        $second = $this->createSignalementForList($territory, 'RELANCE-LIST-002');
        $this->createState(
            $second,
            RelanceType::RELANCE_2,
            $referenceAt->modify('-10 days'),
            $referenceAt->modify('-40 days'),
            RelanceType::RELANCE_1,
        );
        $third = $this->createSignalementForList($territory, 'RELANCE-LIST-003');
        $this->createState($third, RelanceType::RELANCE_3, $referenceAt->modify('-10 days'));
        $closed = $this->createSignalementForList($territory, 'RELANCE-LIST-004', SignalementStatus::CLOSED);
        $this->createState($closed, RelanceType::RELANCE_LOOP, $referenceAt->modify('-5 days'));
        $atReference = $this->createSignalementForList($territory, 'RELANCE-LIST-005');
        $this->createState($atReference, RelanceType::RELANCE_1, $referenceAt);
        $future = $this->createSignalementForList($territory, 'RELANCE-LIST-006');
        $this->createState($future, RelanceType::RELANCE_2, $referenceAt->modify('+1 day'));
        $undefined = $this->createSignalementForList($territory, 'RELANCE-LIST-007');
        $this->createState($undefined, RelanceType::RELANCE_3, null);
        $this->insertStateForOtherContext($oldest);

        $filters = new RelanceStatisticsFilters();
        $filters->territory = $territory;
        $statistics = $this->query->getStatistics($filters, $referenceAt);
        self::assertSame(7, $this->listQuery->count($filters, $referenceAt, null));
        self::assertSame($statistics['tracked'], $this->listQuery->count($filters, $referenceAt, null));
        self::assertSame($statistics['toSend'], $this->listQuery->count($filters, $referenceAt, 'toSend'));
        self::assertSame($statistics['upcoming'], $this->listQuery->count($filters, $referenceAt, 'upcoming'));
        self::assertSame($statistics['overdueIneligible'], $this->listQuery->count($filters, $referenceAt, 'overdueIneligible'));
        self::assertSame($statistics['undefinedDeadline'], $this->listQuery->count($filters, $referenceAt, 'undefinedDeadline'));
        self::assertSame(
            array_sum(array_column($statistics['byType'], 'toSend')),
            $this->listQuery->count($filters, $referenceAt, 'averageDelayDays'),
        );

        $firstPage = $this->listQuery->findPage($filters, $referenceAt, null, 1, 2);
        $secondPage = $this->listQuery->findPage($filters, $referenceAt, null, 2, 2);
        $lastPage = $this->listQuery->findPage($filters, $referenceAt, null, 4, 2);

        self::assertSame([$oldest->getUuid(), $second->getUuid()], array_column($firstPage, 'signalement_uuid'));
        self::assertSame([$third->getUuid(), $closed->getUuid()], array_column($secondPage, 'signalement_uuid'));
        self::assertSame([$undefined->getUuid()], array_column($lastPage, 'signalement_uuid'));
        self::assertSame(20, $firstPage[0]['delay_days']);
        self::assertTrue($firstPage[0]['is_eligible']);
        self::assertFalse($secondPage[1]['is_eligible']);
        self::assertNull($lastPage[0]['next_relance_at']);
        self::assertNull($lastPage[0]['delay_days']);

        self::assertSame(3, $statistics['toSend']);
        self::assertSame(2, $statistics['upcoming']);
        self::assertSame(1, $statistics['overdueIneligible']);
        self::assertSame(1, $statistics['undefinedDeadline']);

        $typeFilters = clone $filters;
        $typeFilters->nextRelanceType = RelanceType::RELANCE_2;
        $typeFilters->lastRelanceType = RelanceType::RELANCE_1->value;
        $typeFilters->deadlineStatus = 'overdue';
        $typeFilters->eligibility = 'eligible';
        self::assertSame(1, $this->listQuery->count($typeFilters, $referenceAt, null));
    }

    private function createSignalement(
        SignalementStatus $status = SignalementStatus::ACTIVE,
        ?bool $isImported = false,
        ?bool $isLogementVacant = null,
        ?bool $isUsagerAbandonProcedure = null,
        ?Territory $territory = null,
    ): Signalement {
        $territory ??= $this->territory();
        $address = (new Address())
            ->setStreet('1 rue de la paix')
            ->setCity('Marseille')
            ->setCityCode('13201')
            ->setPostCode('13001')
            ->setTerritory($territory);
        $signalement = (new Signalement())
            ->setProfileDeclarant(ProfileDeclarant::LOCATAIRE)
            ->setIsCguAccepted(true)
            ->setStatut($status)
            ->setIsImported($isImported)
            ->setIsLogementVacant($isLogementVacant)
            ->setIsUsagerAbandonProcedure($isUsagerAbandonProcedure)
            ->setAddress($address);

        $this->entityManager->persist($address);
        $this->entityManager->persist($signalement);
        $this->entityManager->flush();

        return $signalement;
    }

    private function createSignalementForList(
        Territory $territory,
        string $reference,
        SignalementStatus $status = SignalementStatus::ACTIVE,
    ): Signalement {
        $signalement = $this->createSignalement($status, false, null, null, $territory)
            ->setReference($reference);
        $this->entityManager->flush();

        return $signalement;
    }

    private function createState(
        Signalement $signalement,
        RelanceType $nextRelanceType,
        ?\DateTimeImmutable $nextRelanceAt,
        ?\DateTimeImmutable $lastRelanceAt = null,
        ?RelanceType $lastRelanceType = null,
    ): SignalementRelanceState {
        $state = (new SignalementRelanceState($signalement, $nextRelanceType))
            ->setNextRelanceAt($nextRelanceAt)
            ->setLastRelanceAt($lastRelanceAt)
            ->setLastRelanceType($lastRelanceType);
        $this->entityManager->persist($state);
        $this->entityManager->flush();

        return $state;
    }

    private function territory(): Territory
    {
        $territory = $this->entityManager->getRepository(Territory::class)->findOneBy(['zip' => '13']);
        if (!$territory instanceof Territory) {
            throw new \LogicException('The territory fixture with zip 13 is required.');
        }

        return $territory;
    }

    private function createTerritory(string $name): Territory
    {
        $baseTerritory = $this->territory();
        $territory = (new Territory())
            ->setZip('998')
            ->setName($name)
            ->setIsActive(true)
            ->setTimezone('Europe/Paris')
            ->setRegion($baseTerritory->getRegion());
        $this->entityManager->persist($territory);
        $this->entityManager->flush();

        return $territory;
    }

    private function insertStateForOtherContext(Signalement $signalement): void
    {
        $this->connection->insert('signalement_relance_state', [
            'signalement_id' => $signalement->getId(),
            'relance_context' => 'OTHER_CONTEXT_FOR_QUERY_ISOLATION',
            'next_relance_type' => RelanceType::RELANCE_2->value,
            'next_relance_at' => '2026-06-30 11:00:00',
            'last_relance_at' => '2026-06-20 09:00:00',
            'last_relance_type' => RelanceType::RELANCE_1->value,
        ]);
    }
}
