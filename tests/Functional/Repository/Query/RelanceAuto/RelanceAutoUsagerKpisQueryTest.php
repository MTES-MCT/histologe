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
    private const string ONE_DAY_AGO = '-1 day';
    private const string FIXED_NOW = '2026-07-01 12:00:00';
    private const string NEXT_RELANCE_AT = '2026-06-30 11:00:00';
    private const string LAST_RELANCE_AT = '2026-06-20 09:00:00';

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
        $referenceAt = new \DateTimeImmutable(self::FIXED_NOW);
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
        $referenceAt = new \DateTimeImmutable(self::FIXED_NOW);
        $territory = $this->territory();
        $anotherTerritory = $this->createTerritory('Relance test territoire');
        $included = $this->createSignalement(SignalementStatus::ACTIVE, false, null, null, $territory);
        $this->createState(
            $included,
            RelanceType::RELANCE_2,
            new \DateTimeImmutable(self::NEXT_RELANCE_AT),
            new \DateTimeImmutable(self::LAST_RELANCE_AT),
            RelanceType::RELANCE_1,
        );
        $excludedByTerritory = $this->createSignalement(SignalementStatus::ACTIVE, false, null, null, $anotherTerritory);
        $this->createState(
            $excludedByTerritory,
            RelanceType::RELANCE_2,
            new \DateTimeImmutable(self::NEXT_RELANCE_AT),
            new \DateTimeImmutable(self::LAST_RELANCE_AT),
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
        $referenceAt = new \DateTimeImmutable(self::FIXED_NOW);
        $this->createState(
            $this->createSignalement(SignalementStatus::ACTIVE, false, null, null),
            RelanceType::RELANCE_1,
            $referenceAt->modify(self::ONE_DAY_AGO),
        );
        $this->createState(
            $this->createSignalement(SignalementStatus::ACTIVE, null, null, null),
            RelanceType::RELANCE_1,
            $referenceAt->modify(self::ONE_DAY_AGO),
        );
        $this->createState(
            $this->createSignalement(SignalementStatus::ACTIVE, false, null, null),
            RelanceType::RELANCE_1,
            $referenceAt->modify(self::ONE_DAY_AGO),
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

    public function testListQueryReturnsNoResultsAndResetsPageWhenNoSignalementsMatch(): void
    {
        $referenceAt = new \DateTimeImmutable(self::FIXED_NOW);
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
        $referenceAt = new \DateTimeImmutable(self::FIXED_NOW);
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
            'next_relance_at' => self::NEXT_RELANCE_AT,
            'last_relance_at' => self::LAST_RELANCE_AT,
            'last_relance_type' => RelanceType::RELANCE_1->value,
        ]);
    }
}
