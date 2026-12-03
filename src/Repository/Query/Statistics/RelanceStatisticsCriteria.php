<?php

namespace App\Repository\Query\Statistics;

use App\Dto\RelanceStatisticsFilters;
use App\Entity\Enum\SignalementStatus;
use Doctrine\DBAL\Query\QueryBuilder;
use Doctrine\DBAL\Types\Types;

final class RelanceStatisticsCriteria
{
    public static function eligibilityExpression(): string
    {
        return '(signalement.statut = :activeStatus'
            .' AND COALESCE(signalement.is_imported = :notImported, FALSE)'
            .' AND (signalement.is_logement_vacant IS NULL OR signalement.is_logement_vacant = :notVacant)'
            .' AND (signalement.is_usager_abandon_procedure IS NULL OR signalement.is_usager_abandon_procedure = :noAbandon))';
    }

    public static function overdueExpression(): string
    {
        return '(relance_state.next_relance_at IS NOT NULL AND relance_state.next_relance_at < :referenceAt)';
    }

    public static function applyEligibilityParameters(QueryBuilder $queryBuilder): void
    {
        $queryBuilder
            ->setParameter('activeStatus', SignalementStatus::ACTIVE->value)
            ->setParameter('notImported', false, Types::BOOLEAN)
            ->setParameter('notVacant', false, Types::BOOLEAN)
            ->setParameter('noAbandon', false, Types::BOOLEAN);
    }

    public static function applyFilters(QueryBuilder $queryBuilder, RelanceStatisticsFilters $filters): void
    {
        if (null !== $filters->territory?->getId()) {
            $queryBuilder
                ->andWhere('signalement.territory_id = :territoryId')
                ->setParameter('territoryId', $filters->territory->getId());
        }

        if (null !== $filters->nextRelanceType) {
            $queryBuilder
                ->andWhere('relance_state.next_relance_type = :nextRelanceType')
                ->setParameter('nextRelanceType', $filters->nextRelanceType->value);
        }

        if ('never' === $filters->lastRelanceType) {
            $queryBuilder->andWhere('relance_state.last_relance_at IS NULL');
        } elseif (null !== $filters->lastRelanceType) {
            $queryBuilder
                ->andWhere('relance_state.last_relance_type = :lastRelanceType')
                ->setParameter('lastRelanceType', $filters->lastRelanceType);
        }

        match ($filters->deadlineStatus) {
            'overdue' => $queryBuilder->andWhere('relance_state.next_relance_at < :referenceAt'),
            'upcoming' => $queryBuilder->andWhere('relance_state.next_relance_at >= :referenceAt'),
            'undefined' => $queryBuilder->andWhere('relance_state.next_relance_at IS NULL'),
            default => null,
        };

        $eligible = self::eligibilityExpression();
        match ($filters->eligibility) {
            'eligible' => $queryBuilder->andWhere($eligible),
            'ineligible' => $queryBuilder->andWhere('NOT '.$eligible),
            default => null,
        };
    }
}
