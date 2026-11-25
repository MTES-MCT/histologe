<?php

namespace App\Repository\Query\RelanceAuto;

use App\Entity\Enum\RelanceContext;
use App\Service\ListFilters\SearchRelanceAuto;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception;
use Doctrine\DBAL\Query\QueryBuilder;
use Doctrine\DBAL\Types\Types;

class RelanceAutoListQuery
{
    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * @return array{
     *     total: int,
     *     results: list<array{
     *         signalement_uuid: string,
     *         signalement_reference: string|null,
     *         territory_zip: string|null,
     *         territory_name: string|null,
     *         next_relance_type: string,
     *         nb_relances: int,
     *         last_relance_at: string|null,
     *         next_relance_at: string|null,
     *         delay_days: int|null,
     *         is_eligible: bool
     *     }>
     * }
     *
     * @throws Exception
     */
    public function findFilteredPaginated(
        SearchRelanceAuto $filters,
        \DateTimeImmutable $referenceAt,
        int $maxResults,
    ): array {
        $total = (int) $this->createQueryBuilder($filters, $referenceAt)
            ->select('COUNT(*)')
            ->executeQuery()
            ->fetchOne();

        $pages = max(1, (int) ceil($total / $maxResults));
        $filters->setPage((string) min($filters->getPage(), $pages));

        $platform = $this->connection->getDatabasePlatform();
        $daysLate = $platform->getDateDiffExpression(':referenceAt', 'relance_state.next_relance_at');
        $overdue = RelanceAutoUsagerCriteria::overdueExpression();
        $eligible = RelanceAutoUsagerCriteria::eligibilityExpression();
        [$orderBy, $orderDirection] = match ($filters->orderType) {
            SearchRelanceAuto::ORDER_NEXT_RELANCE_ASC => ['relance_state.next_relance_at', 'ASC'],
            SearchRelanceAuto::ORDER_NB_RELANCES_DESC => ['relance_state.nb_relances', 'DESC'],
            SearchRelanceAuto::ORDER_NB_RELANCES_ASC => ['relance_state.nb_relances', 'ASC'],
            SearchRelanceAuto::ORDER_LAST_RELANCE_ASC => ['relance_state.last_relance_at', 'ASC'],
            SearchRelanceAuto::ORDER_LAST_RELANCE_DESC => ['relance_state.last_relance_at', 'DESC'],
            default => ['relance_state.next_relance_at', 'DESC'],
        };

        $queryBuilder = $this->createQueryBuilder($filters, $referenceAt)
            ->select(
                'signalement.uuid AS signalement_uuid',
                'signalement.reference AS signalement_reference',
                'territory.zip AS territory_zip',
                'territory.name AS territory_name',
                'relance_state.next_relance_type AS next_relance_type',
                'relance_state.nb_relances AS nb_relances',
                'relance_state.last_relance_at AS last_relance_at',
                'relance_state.next_relance_at AS next_relance_at',
                'CASE WHEN '.$overdue.' THEN '.$daysLate.' ELSE NULL END AS delay_days',
                'CASE WHEN '.$eligible.' THEN 1 ELSE 0 END AS is_eligible',
            );

        if (
            str_starts_with($orderBy, 'relance_state.next_relance_at')
            || str_starts_with($orderBy, 'relance_state.last_relance_at')
        ) {
            $queryBuilder->orderBy('CASE WHEN '.$orderBy.' IS NULL THEN 1 ELSE 0 END', 'ASC');
        }

        $rows = $queryBuilder
            ->addOrderBy($orderBy, $orderDirection)
            ->addOrderBy('signalement.id', 'ASC')
            ->setFirstResult(($filters->getPage() - 1) * $maxResults)
            ->setMaxResults($maxResults)
            ->executeQuery()
            ->fetchAllAssociative();

        return [
            'total' => $total,
            'results' => array_values(array_map(static fn (array $row): array => [
                'signalement_uuid' => (string) $row['signalement_uuid'],
                'signalement_reference' => null !== $row['signalement_reference'] ? (string) $row['signalement_reference'] : null,
                'territory_zip' => null !== $row['territory_zip'] ? (string) $row['territory_zip'] : null,
                'territory_name' => null !== $row['territory_name'] ? (string) $row['territory_name'] : null,
                'next_relance_type' => (string) $row['next_relance_type'],
                'nb_relances' => (int) $row['nb_relances'],
                'last_relance_at' => null !== $row['last_relance_at'] ? (string) $row['last_relance_at'] : null,
                'next_relance_at' => null !== $row['next_relance_at'] ? (string) $row['next_relance_at'] : null,
                'delay_days' => null !== $row['delay_days'] ? (int) $row['delay_days'] : null,
                'is_eligible' => (bool) $row['is_eligible'],
            ], $rows)),
        ];
    }

    private function createQueryBuilder(
        SearchRelanceAuto $filters,
        \DateTimeImmutable $referenceAt,
    ): QueryBuilder {
        $queryBuilder = $this->connection->createQueryBuilder()
            ->from('signalement_relance_state', 'relance_state')
            ->innerJoin('relance_state', 'signalement', 'signalement', 'signalement.id = relance_state.signalement_id')
            ->leftJoin('signalement', 'territory', 'territory', 'territory.id = signalement.territory_id')
            ->where('relance_state.relance_context = :context')
            ->setParameter('context', RelanceContext::FEEDBACK_USAGER->value)
            ->setParameter('referenceAt', $referenceAt, Types::DATETIME_IMMUTABLE);

        RelanceAutoUsagerCriteria::applyEligibilityParameters($queryBuilder);
        RelanceAutoUsagerCriteria::applyFilters($queryBuilder, $filters);

        return $queryBuilder;
    }
}
