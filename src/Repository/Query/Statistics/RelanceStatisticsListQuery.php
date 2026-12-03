<?php

namespace App\Repository\Query\Statistics;

use App\Dto\RelanceStatisticsFilters;
use App\Entity\Enum\RelanceContext;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Types\Types;

class RelanceStatisticsListQuery
{
    public function __construct(private readonly Connection $connection)
    {
    }

    public function count(RelanceStatisticsFilters $filters, \DateTimeImmutable $referenceAt, ?string $indicator): int
    {
        $queryBuilder = $this->createQueryBuilder($filters, $referenceAt, $indicator)
            ->select('COUNT(*)');

        return (int) $queryBuilder->executeQuery()->fetchOne();
    }

    /**
     * @return list<array{
     *     signalement_uuid: string,
     *     signalement_reference: string|null,
     *     territory_zip: string|null,
     *     territory_name: string|null,
     *     next_relance_type: string,
     *     last_relance_at: string|null,
     *     next_relance_at: string|null,
     *     delay_days: int|null,
     *     is_eligible: bool
     * }>
     */
    public function findPage(
        RelanceStatisticsFilters $filters,
        \DateTimeImmutable $referenceAt,
        ?string $indicator,
        int $page,
        int $pageSize,
    ): array {
        $platform = $this->connection->getDatabasePlatform();
        $daysLate = $platform->getDateDiffExpression(':referenceAt', 'relance_state.next_relance_at');
        $overdue = RelanceStatisticsCriteria::overdueExpression();
        $eligible = RelanceStatisticsCriteria::eligibilityExpression();

        $rows = $this->createQueryBuilder($filters, $referenceAt, $indicator)
            ->select(
                'signalement.uuid AS signalement_uuid',
                'signalement.reference AS signalement_reference',
                'territory.zip AS territory_zip',
                'territory.name AS territory_name',
                'relance_state.next_relance_type AS next_relance_type',
                'relance_state.last_relance_at AS last_relance_at',
                'relance_state.next_relance_at AS next_relance_at',
                'CASE WHEN '.$overdue.' THEN '.$daysLate.' ELSE NULL END AS delay_days',
                'CASE WHEN '.$eligible.' THEN 1 ELSE 0 END AS is_eligible',
            )
            ->orderBy('CASE WHEN relance_state.next_relance_at IS NULL THEN 1 ELSE 0 END')
            ->addOrderBy('relance_state.next_relance_at', 'ASC')
            ->addOrderBy('signalement.id', 'ASC')
            ->setFirstResult(($page - 1) * $pageSize)
            ->setMaxResults($pageSize)
            ->executeQuery()
            ->fetchAllAssociative();

        return array_map(static fn (array $row): array => [
            'signalement_uuid' => (string) $row['signalement_uuid'],
            'signalement_reference' => null !== $row['signalement_reference'] ? (string) $row['signalement_reference'] : null,
            'territory_zip' => null !== $row['territory_zip'] ? (string) $row['territory_zip'] : null,
            'territory_name' => null !== $row['territory_name'] ? (string) $row['territory_name'] : null,
            'next_relance_type' => (string) $row['next_relance_type'],
            'last_relance_at' => null !== $row['last_relance_at'] ? (string) $row['last_relance_at'] : null,
            'next_relance_at' => null !== $row['next_relance_at'] ? (string) $row['next_relance_at'] : null,
            'delay_days' => null !== $row['delay_days'] ? (int) $row['delay_days'] : null,
            'is_eligible' => (bool) $row['is_eligible'],
        ], $rows);
    }

    private function createQueryBuilder(
        RelanceStatisticsFilters $filters,
        \DateTimeImmutable $referenceAt,
        ?string $indicator,
    ): \Doctrine\DBAL\Query\QueryBuilder {
        $queryBuilder = $this->connection->createQueryBuilder()
            ->from('signalement_relance_state', 'relance_state')
            ->innerJoin('relance_state', 'signalement', 'signalement', 'signalement.id = relance_state.signalement_id')
            ->leftJoin('signalement', 'territory', 'territory', 'territory.id = signalement.territory_id')
            ->where('relance_state.relance_context = :context')
            ->setParameter('context', RelanceContext::FEEDBACK_USAGER->value)
            ->setParameter('referenceAt', $referenceAt, Types::DATETIME_IMMUTABLE);

        RelanceStatisticsCriteria::applyEligibilityParameters($queryBuilder);
        RelanceStatisticsCriteria::applyFilters($queryBuilder, $filters);
        $this->applyIndicator($queryBuilder, $indicator);

        return $queryBuilder;
    }

    private function applyIndicator(\Doctrine\DBAL\Query\QueryBuilder $queryBuilder, ?string $indicator): void
    {
        $overdue = RelanceStatisticsCriteria::overdueExpression();
        $eligible = RelanceStatisticsCriteria::eligibilityExpression();

        match ($indicator) {
            'toSend', 'averageDelayDays' => $queryBuilder->andWhere('('.$overdue.' AND '.$eligible.')'),
            'upcoming' => $queryBuilder->andWhere('relance_state.next_relance_at >= :referenceAt'),
            'overdueIneligible' => $queryBuilder->andWhere('('.$overdue.' AND NOT '.$eligible.')'),
            'undefinedDeadline' => $queryBuilder->andWhere('relance_state.next_relance_at IS NULL'),
            default => null,
        };
    }
}
