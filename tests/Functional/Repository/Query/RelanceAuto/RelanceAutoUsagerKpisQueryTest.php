<?php

namespace App\Tests\Functional\Repository\Query\RelanceAuto;

use App\Entity\Address;
use App\Entity\Enum\ProfileDeclarant;
use App\Entity\Enum\RelanceType;
use App\Entity\Enum\SignalementStatus;
use App\Entity\Signalement;
use App\Entity\SignalementRelanceState;
use App\Entity\Territory;
use App\Repository\Query\RelanceAuto\RelanceAutoListQuery;
use App\Repository\Query\RelanceAuto\RelanceAutoUsagerKpisQuery;
use App\Service\ListFilters\SearchRelanceAuto;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

class RelanceAutoUsagerKpisQueryTest extends KernelTestCase
{
    private EntityManagerInterface $entityManager;

    private Connection $connection;

    private RelanceAutoUsagerKpisQuery $query;

    private RelanceAutoListQuery $listQuery;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $this->connection = $this->entityManager->getConnection();
        $this->connection->beginTransaction();
        $this->query = new RelanceAutoUsagerKpisQuery($this->connection);
        $this->listQuery = new RelanceAutoListQuery($this->connection);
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

        $filters = new SearchRelanceAuto();
        $filters->eligibility = 'all';
        $kpis = $this->query->getKpis($filters, $referenceAt);

        self::assertSame(11, $kpis['toSend']);
        self::assertSame(2, $kpis['upcoming']);
        self::assertSame(5, $kpis['overdueIneligible']);
        self::assertSame(1347 / 11, $kpis['averageDelayDays']);
        self::assertSame([
            'under7' => 2,
            'days7to30' => 2,
            'days31to90' => 2,
            'days91to180' => 2,
            'days181to365' => 2,
            'over365' => 1,
        ], $kpis['delayGroups']);

        $upcomingFilters = new SearchRelanceAuto();
        $upcomingFilters->deadlineStatus = 'upcoming';
        self::assertSame(2, array_sum(array_column($this->query->getKpis($upcomingFilters, $referenceAt)['byType'], 'total')));

        $overdueFilters = new SearchRelanceAuto();
        $overdueFilters->deadlineStatus = 'overdue';
        $overdueFilters->eligibility = 'all';
        self::assertSame(16, array_sum(array_column($this->query->getKpis($overdueFilters, $referenceAt)['byType'], 'total')));

        $typeTotals = array_sum(array_column($kpis['byType'], 'total'));
        $typeToSend = array_sum(array_column($kpis['byType'], 'toSend'));
        self::assertSame(19, $typeTotals);
        self::assertSame($kpis['toSend'], $typeToSend);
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

        $filters = new SearchRelanceAuto();
        $filters->territory = $territory;
        $filters->nextRelanceType = RelanceType::RELANCE_2;
        $filters->lastRelanceType = RelanceType::RELANCE_1->value;
        $filters->deadlineStatus = 'overdue';
        $filters->eligibility = 'eligible';

        $statistics = $this->query->getKpis($filters, $referenceAt);

        self::assertSame(1, array_sum(array_column($statistics['byType'], 'total')));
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

        $eligibleFilters = new SearchRelanceAuto();
        $eligibleFilters->eligibility = 'eligible';
        $eligible = $this->query->getKpis($eligibleFilters, $referenceAt);
        self::assertSame(2, array_sum(array_column($eligible['byType'], 'total')));
        self::assertSame(2, $eligible['toSend']);

        $ineligibleFilters = new SearchRelanceAuto();
        $ineligibleFilters->eligibility = 'ineligible';
        $ineligible = $this->query->getKpis($ineligibleFilters, $referenceAt);
        self::assertSame(1, array_sum(array_column($ineligible['byType'], 'total')));
        self::assertSame(1, $ineligible['overdueIneligible']);

        $neverRelancedFilters = new SearchRelanceAuto();
        $neverRelancedFilters->lastRelanceType = 'never';
        $neverRelancedFilters->eligibility = 'all';
        $neverRelanced = $this->query->getKpis($neverRelancedFilters, $referenceAt);
        self::assertSame(2, array_sum(array_column($neverRelanced['byType'], 'total')));

        $emptyFilters = new SearchRelanceAuto();
        $emptyFilters->nextRelanceType = RelanceType::RELANCE_LOOP;
        $empty = $this->query->getKpis($emptyFilters, $referenceAt);
        self::assertSame(0, array_sum(array_column($empty['byType'], 'total')));
        self::assertSame(0, $empty['toSend']);
        self::assertNull($empty['averageDelayDays']);
        self::assertSame(0, array_sum($empty['delayGroups']));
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

        $filters = new SearchRelanceAuto();
        $filters->territory = $territory;
        $filters->eligibility = 'all';
        $filters->orderType = SearchRelanceAuto::ORDER_NEXT_RELANCE_ASC;
        $statistics = $this->query->getKpis($filters, $referenceAt);
        self::assertSame(7, $this->listCount($filters, $referenceAt));
        self::assertSame(array_sum(array_column($statistics['byType'], 'total')), $this->listCount($filters, $referenceAt));

        $toSendFilters = clone $filters;
        $toSendFilters->deadlineStatus = 'overdue';
        $toSendFilters->eligibility = 'eligible';
        self::assertSame($statistics['toSend'], $this->listCount($toSendFilters, $referenceAt));

        $upcomingFilters = clone $filters;
        $upcomingFilters->deadlineStatus = 'upcoming';
        self::assertSame($statistics['upcoming'], $this->listCount($upcomingFilters, $referenceAt));

        $overdueIneligibleFilters = clone $filters;
        $overdueIneligibleFilters->deadlineStatus = 'overdue';
        $overdueIneligibleFilters->eligibility = 'ineligible';
        self::assertSame($statistics['overdueIneligible'], $this->listCount($overdueIneligibleFilters, $referenceAt));

        self::assertSame(
            array_sum(array_column($statistics['byType'], 'toSend')),
            $this->listCount($toSendFilters, $referenceAt),
        );

        $firstPageFilters = clone $filters;
        $firstPageFilters->setPage('1');
        $firstPage = $this->listQuery->findFilteredPaginated($firstPageFilters, $referenceAt, 2);
        $secondPageFilters = clone $filters;
        $secondPageFilters->setPage('2');
        $secondPage = $this->listQuery->findFilteredPaginated($secondPageFilters, $referenceAt, 2);
        $lastPageFilters = clone $filters;
        $lastPageFilters->setPage('4');
        $lastPage = $this->listQuery->findFilteredPaginated($lastPageFilters, $referenceAt, 2);

        self::assertSame(7, $firstPage['total']);
        self::assertSame([$oldest->getUuid(), $second->getUuid()], array_column($firstPage['results'], 'signalement_uuid'));
        self::assertSame([$third->getUuid(), $closed->getUuid()], array_column($secondPage['results'], 'signalement_uuid'));
        self::assertSame([$undefined->getUuid()], array_column($lastPage['results'], 'signalement_uuid'));
        self::assertSame(20, $firstPage['results'][0]['delay_days']);
        self::assertTrue($firstPage['results'][0]['is_eligible']);
        self::assertFalse($secondPage['results'][1]['is_eligible']);
        self::assertNull($lastPage['results'][0]['next_relance_at']);
        self::assertNull($lastPage['results'][0]['delay_days']);

        $outOfRangePageFilters = clone $filters;
        $outOfRangePageFilters->setPage('999');
        $outOfRangePage = $this->listQuery->findFilteredPaginated($outOfRangePageFilters, $referenceAt, 2);
        self::assertSame(4, $outOfRangePageFilters->getPage());
        self::assertSame([$undefined->getUuid()], array_column($outOfRangePage['results'], 'signalement_uuid'));

        self::assertSame(3, $statistics['toSend']);
        self::assertSame(2, $statistics['upcoming']);
        self::assertSame(1, $statistics['overdueIneligible']);

        $typeFilters = clone $filters;
        $typeFilters->nextRelanceType = RelanceType::RELANCE_2;
        $typeFilters->lastRelanceType = RelanceType::RELANCE_1->value;
        $typeFilters->deadlineStatus = 'overdue';
        $typeFilters->eligibility = 'eligible';
        self::assertSame(1, $this->listCount($typeFilters, $referenceAt));
    }

    public function testListQuerySupportsAllSortOptionsWithNullDatesLastAndStablePagination(): void
    {
        $referenceAt = new \DateTimeImmutable('2026-07-01 12:00:00');
        $territory = $this->createTerritory('Territoire tri relances');

        $first = $this->createSignalementForList($territory, 'RELANCE-SORT-001');
        $this->createState(
            $first,
            RelanceType::RELANCE_2,
            $referenceAt->modify('+2 days'),
            $referenceAt->modify('-5 days'),
            RelanceType::RELANCE_1,
            3,
        );
        $second = $this->createSignalementForList($territory, 'RELANCE-SORT-002');
        $this->createState(
            $second,
            RelanceType::RELANCE_2,
            $referenceAt->modify('+2 days'),
            null,
            null,
            9,
        );
        $third = $this->createSignalementForList($territory, 'RELANCE-SORT-003');
        $this->createState(
            $third,
            RelanceType::RELANCE_2,
            $referenceAt->modify('-1 day'),
            $referenceAt->modify('-20 days'),
            RelanceType::RELANCE_1,
            1,
        );
        $fourth = $this->createSignalementForList($territory, 'RELANCE-SORT-004');
        $this->createState(
            $fourth,
            RelanceType::RELANCE_2,
            null,
            $referenceAt->modify('-20 days'),
            RelanceType::RELANCE_1,
            7,
        );
        $fifth = $this->createSignalementForList($territory, 'RELANCE-SORT-005');
        $this->createState(
            $fifth,
            RelanceType::RELANCE_2,
            $referenceAt->modify('-3 days'),
            null,
            null,
            4,
        );

        $expectedByOrder = [
            SearchRelanceAuto::ORDER_NEXT_RELANCE_DESC => [$first, $second, $third, $fifth, $fourth],
            SearchRelanceAuto::ORDER_NEXT_RELANCE_ASC => [$fifth, $third, $first, $second, $fourth],
            SearchRelanceAuto::ORDER_NB_RELANCES_DESC => [$second, $fourth, $fifth, $first, $third],
            SearchRelanceAuto::ORDER_NB_RELANCES_ASC => [$third, $first, $fifth, $fourth, $second],
            SearchRelanceAuto::ORDER_LAST_RELANCE_ASC => [$third, $fourth, $first, $second, $fifth],
            SearchRelanceAuto::ORDER_LAST_RELANCE_DESC => [$first, $third, $fourth, $second, $fifth],
        ];

        foreach ($expectedByOrder as $orderType => $expectedSignalements) {
            $filters = new SearchRelanceAuto();
            $filters->territory = $territory;
            $filters->eligibility = 'all';
            $filters->orderType = $orderType;
            $result = $this->listQuery->findFilteredPaginated($filters, $referenceAt, 10);

            $expectedUuids = array_map(
                static fn (Signalement $signalement): string => $signalement->getUuid(),
                $expectedSignalements,
            );
            self::assertSame($expectedUuids, array_column($result['results'], 'signalement_uuid'));
        }

        $invalidFilters = new SearchRelanceAuto();
        $invalidFilters->territory = $territory;
        $invalidFilters->eligibility = 'all';
        $invalidFilters->orderType = 'untrusted-column-DESC';
        $invalidResult = $this->listQuery->findFilteredPaginated($invalidFilters, $referenceAt, 10);
        $expectedDefaultOrder = array_map(
            static fn (Signalement $signalement): string => $signalement->getUuid(),
            $expectedByOrder[SearchRelanceAuto::DEFAULT_ORDER_TYPE],
        );
        self::assertSame($expectedDefaultOrder, array_column($invalidResult['results'], 'signalement_uuid'));

        $filteredPage = new SearchRelanceAuto();
        $filteredPage->territory = $territory;
        $filteredPage->nextRelanceType = RelanceType::RELANCE_2;
        $filteredPage->deadlineStatus = 'overdue';
        $filteredPage->eligibility = 'eligible';
        $filteredPage->orderType = SearchRelanceAuto::ORDER_NB_RELANCES_ASC;
        $filteredPage->setPage('2');
        $result = $this->listQuery->findFilteredPaginated($filteredPage, $referenceAt, 1);

        self::assertSame(2, $result['total']);
        self::assertSame([$fifth->getUuid()], array_column($result['results'], 'signalement_uuid'));

        $firstTiedPage = new SearchRelanceAuto();
        $firstTiedPage->territory = $territory;
        $firstTiedPage->eligibility = 'all';
        $firstTiedPage->orderType = SearchRelanceAuto::ORDER_NEXT_RELANCE_DESC;
        $firstTiedPage->setPage('1');
        $firstPage = $this->listQuery->findFilteredPaginated($firstTiedPage, $referenceAt, 1);
        $secondTiedPage = clone $firstTiedPage;
        $secondTiedPage->setPage('2');
        $secondPage = $this->listQuery->findFilteredPaginated($secondTiedPage, $referenceAt, 1);

        self::assertSame([$first->getUuid()], array_column($firstPage['results'], 'signalement_uuid'));
        self::assertSame([$second->getUuid()], array_column($secondPage['results'], 'signalement_uuid'));
    }

    public function testListQueryReturnsNoResultsAndResetsPageWhenNoSignalementsMatch(): void
    {
        $referenceAt = new \DateTimeImmutable('2026-07-01 12:00:00');
        $filters = new SearchRelanceAuto();
        $filters->territory = $this->createTerritory('Territoire sans relance');
        $filters->setPage('5');

        $result = $this->listQuery->findFilteredPaginated($filters, $referenceAt, 2);

        self::assertSame(0, $result['total']);
        self::assertSame([], $result['results']);
        self::assertSame(1, $filters->getPage());
    }

    public function testListAndKpisUseTheSameDateTimeReferenceWithinTheDay(): void
    {
        $referenceAt = new \DateTimeImmutable('2026-07-01 12:00:00');
        $territory = $this->createTerritory('Territoire frontière relances');

        $overdue = $this->createSignalementForList($territory, 'RELANCE-TIME-001');
        $this->createState($overdue, RelanceType::RELANCE_1, $referenceAt->modify('-1 second'));
        $atReference = $this->createSignalementForList($territory, 'RELANCE-TIME-002');
        $this->createState($atReference, RelanceType::RELANCE_1, $referenceAt);
        $upcoming = $this->createSignalementForList($territory, 'RELANCE-TIME-003');
        $this->createState($upcoming, RelanceType::RELANCE_1, $referenceAt->modify('+1 second'));

        $filters = new SearchRelanceAuto();
        $filters->territory = $territory;
        $filters->orderType = SearchRelanceAuto::ORDER_NEXT_RELANCE_ASC;
        $statistics = $this->query->getKpis($filters, $referenceAt);

        self::assertSame(1, $statistics['toSend']);
        self::assertSame(2, $statistics['upcoming']);

        $overdueFilters = clone $filters;
        $overdueFilters->deadlineStatus = 'overdue';
        self::assertSame(1, $this->listCount($overdueFilters, $referenceAt));

        $upcomingFilters = clone $filters;
        $upcomingFilters->deadlineStatus = 'upcoming';
        self::assertSame(2, $this->listCount($upcomingFilters, $referenceAt));
        self::assertSame(
            [$overdue->getUuid(), $atReference->getUuid(), $upcoming->getUuid()],
            array_column($this->listQuery->findFilteredPaginated($filters, $referenceAt, 10)['results'], 'signalement_uuid'),
        );
    }

    private function listCount(SearchRelanceAuto $filters, \DateTimeImmutable $referenceAt): int
    {
        return $this->listQuery->findFilteredPaginated($filters, $referenceAt, 1)['total'];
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
        int $nbRelances = 0,
    ): SignalementRelanceState {
        $state = (new SignalementRelanceState($signalement, $nextRelanceType))
            ->setNextRelanceAt($nextRelanceAt)
            ->setLastRelanceAt($lastRelanceAt)
            ->setLastRelanceType($lastRelanceType)
            ->setNbRelances($nbRelances);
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
