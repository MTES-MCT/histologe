<?php

namespace App\Repository\Query\RelanceAuto;

use App\Entity\Enum\RelanceContext;
use App\Entity\Enum\RelanceType;
use App\Service\ListFilters\SearchRelanceAuto;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception;
use Doctrine\DBAL\Types\Types;

class RelanceAutoUsagerKpisQuery
{
    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * @return array{
     *     toSend: int,
     *     upcoming: int,
     *     overdueIneligible: int,
     *     averageDelayDays: float|null,
     *     byType: array<string, array{total: int, toSend: int}>,
     *     delayGroups: array{under7: int, days7to30: int, days31to90: int, days91to180: int, days181to365: int, over365: int}
     * }
     *
     * @throws Exception
     */
    public function getKpis(SearchRelanceAuto $filters, \DateTimeImmutable $referenceAt): array
    {
        $platform = $this->connection->getDatabasePlatform();
        $daysLate = $platform->getDateDiffExpression(':referenceAt', 'relance_state.next_relance_at');
        $overdue = RelanceAutoUsagerCriteria::overdueExpression();
        $eligible = RelanceAutoUsagerCriteria::eligibilityExpression();
        $eligibleOverdue = '('.$overdue.' AND '.$eligible.')';

        $queryBuilder = $this->connection->createQueryBuilder()
            ->select('relance_state.next_relance_type AS next_relance_type')
            ->addSelect('COUNT(*) AS total_count')
            ->addSelect('SUM(CASE WHEN '.$eligibleOverdue.' THEN 1 ELSE 0 END) AS to_send_count')
            ->addSelect('SUM(CASE WHEN relance_state.next_relance_at >= :referenceAt THEN 1 ELSE 0 END) AS upcoming_count')
            ->addSelect('SUM(CASE WHEN '.$overdue.' AND NOT '.$eligible.' THEN 1 ELSE 0 END) AS overdue_ineligible_count')
            ->addSelect('SUM(CASE WHEN '.$eligibleOverdue.' THEN '.$daysLate.' ELSE 0 END) AS delay_days_sum')
            ->addSelect('SUM(CASE WHEN '.$eligibleOverdue.' THEN 1 ELSE 0 END) AS delay_count')
            ->addSelect('SUM(CASE WHEN '.$eligibleOverdue.' AND '.$daysLate.' >= 0 AND '.$daysLate.' < 7 THEN 1 ELSE 0 END) AS delay_under_7')
            ->addSelect('SUM(CASE WHEN '.$eligibleOverdue.' AND '.$daysLate.' BETWEEN 7 AND 30 THEN 1 ELSE 0 END) AS delay_7_to_30')
            ->addSelect('SUM(CASE WHEN '.$eligibleOverdue.' AND '.$daysLate.' BETWEEN 31 AND 90 THEN 1 ELSE 0 END) AS delay_31_to_90')
            ->addSelect('SUM(CASE WHEN '.$eligibleOverdue.' AND '.$daysLate.' BETWEEN 91 AND 180 THEN 1 ELSE 0 END) AS delay_91_to_180')
            ->addSelect('SUM(CASE WHEN '.$eligibleOverdue.' AND '.$daysLate.' BETWEEN 181 AND 365 THEN 1 ELSE 0 END) AS delay_181_to_365')
            ->addSelect('SUM(CASE WHEN '.$eligibleOverdue.' AND '.$daysLate.' > 365 THEN 1 ELSE 0 END) AS delay_over_365')
            ->from('signalement_relance_state', 'relance_state')
            ->innerJoin('relance_state', 'signalement', 'signalement', 'signalement.id = relance_state.signalement_id')
            ->where('relance_state.relance_context = :context')
            ->groupBy('relance_state.next_relance_type')
            ->setParameter('context', RelanceContext::FEEDBACK_USAGER->value)
            ->setParameter('referenceAt', $referenceAt, Types::DATETIME_IMMUTABLE);

        RelanceAutoUsagerCriteria::applyEligibilityParameters($queryBuilder);
        RelanceAutoUsagerCriteria::applyFilters($queryBuilder, $filters);

        $rows = $queryBuilder->executeQuery()->fetchAllAssociative();
        $byType = [];
        foreach (RelanceType::cases() as $type) {
            $byType[$type->value] = ['total' => 0, 'toSend' => 0];
        }

        $toSend = 0;
        $upcoming = 0;
        $overdueIneligible = 0;
        $delayDaysSum = 0;
        $delayCount = 0;
        $delayGroups = [
            'under7' => 0,
            'days7to30' => 0,
            'days31to90' => 0,
            'days91to180' => 0,
            'days181to365' => 0,
            'over365' => 0,
        ];

        foreach ($rows as $row) {
            $type = (string) $row['next_relance_type'];
            $totalForType = (int) $row['total_count'];
            $toSendForType = (int) $row['to_send_count'];
            $byType[$type] = ['total' => $totalForType, 'toSend' => $toSendForType];
            $toSend += $toSendForType;
            $upcoming += (int) $row['upcoming_count'];
            $overdueIneligible += (int) $row['overdue_ineligible_count'];
            $delayDaysSum += (int) $row['delay_days_sum'];
            $delayCount += (int) $row['delay_count'];
            $delayGroups['under7'] += (int) $row['delay_under_7'];
            $delayGroups['days7to30'] += (int) $row['delay_7_to_30'];
            $delayGroups['days31to90'] += (int) $row['delay_31_to_90'];
            $delayGroups['days91to180'] += (int) $row['delay_91_to_180'];
            $delayGroups['days181to365'] += (int) $row['delay_181_to_365'];
            $delayGroups['over365'] += (int) $row['delay_over_365'];
        }

        return [
            'toSend' => $toSend,
            'upcoming' => $upcoming,
            'overdueIneligible' => $overdueIneligible,
            'averageDelayDays' => 0 < $delayCount ? $delayDaysSum / $delayCount : null,
            'byType' => $byType,
            'delayGroups' => $delayGroups,
        ];
    }
}
