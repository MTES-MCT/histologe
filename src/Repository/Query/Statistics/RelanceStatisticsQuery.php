<?php

namespace App\Repository\Query\Statistics;

use App\Dto\RelanceStatisticsFilters;
use App\Entity\Enum\RelanceContext;
use App\Entity\Enum\RelanceType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Types\Types;

class RelanceStatisticsQuery
{
    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * @return array{
     *     tracked: int,
     *     toSend: int,
     *     upcoming: int,
     *     overdueIneligible: int,
     *     undefinedDeadline: int,
     *     averageDelayDays: float|null,
     *     byType: array<string, array{total: int, toSend: int}>,
     *     delayBuckets: array{under7: int, days7to30: int, days31to90: int, days91to180: int, days181to365: int, over365: int}
     * }
     */
    public function getStatistics(RelanceStatisticsFilters $filters, \DateTimeImmutable $referenceAt): array
    {
        $platform = $this->connection->getDatabasePlatform();
        $daysLate = $platform->getDateDiffExpression(':referenceAt', 'relance_state.next_relance_at');
        $overdue = RelanceStatisticsCriteria::overdueExpression();
        $eligible = RelanceStatisticsCriteria::eligibilityExpression();
        $eligibleOverdue = '('.$overdue.' AND '.$eligible.')';

        $queryBuilder = $this->connection->createQueryBuilder()
            ->select('relance_state.next_relance_type AS next_relance_type')
            ->addSelect('COUNT(*) AS total_count')
            ->addSelect('SUM(CASE WHEN '.$eligibleOverdue.' THEN 1 ELSE 0 END) AS to_send_count')
            ->addSelect('SUM(CASE WHEN relance_state.next_relance_at >= :referenceAt THEN 1 ELSE 0 END) AS upcoming_count')
            ->addSelect('SUM(CASE WHEN '.$overdue.' AND NOT '.$eligible.' THEN 1 ELSE 0 END) AS overdue_ineligible_count')
            ->addSelect('SUM(CASE WHEN relance_state.next_relance_at IS NULL THEN 1 ELSE 0 END) AS undefined_count')
            ->addSelect('SUM(CASE WHEN '.$eligibleOverdue.' THEN '.$daysLate.' ELSE 0 END) AS delay_days_sum')
            ->addSelect('SUM(CASE WHEN '.$eligibleOverdue.' THEN 1 ELSE 0 END) AS delay_count')
            ->addSelect('SUM(CASE WHEN '.$eligibleOverdue.' AND '.$daysLate.' >= 0 AND '.$daysLate.' < 7 THEN 1 ELSE 0 END) AS bucket_under_7')
            ->addSelect('SUM(CASE WHEN '.$eligibleOverdue.' AND '.$daysLate.' BETWEEN 7 AND 30 THEN 1 ELSE 0 END) AS bucket_7_to_30')
            ->addSelect('SUM(CASE WHEN '.$eligibleOverdue.' AND '.$daysLate.' BETWEEN 31 AND 90 THEN 1 ELSE 0 END) AS bucket_31_to_90')
            ->addSelect('SUM(CASE WHEN '.$eligibleOverdue.' AND '.$daysLate.' BETWEEN 91 AND 180 THEN 1 ELSE 0 END) AS bucket_91_to_180')
            ->addSelect('SUM(CASE WHEN '.$eligibleOverdue.' AND '.$daysLate.' BETWEEN 181 AND 365 THEN 1 ELSE 0 END) AS bucket_181_to_365')
            ->addSelect('SUM(CASE WHEN '.$eligibleOverdue.' AND '.$daysLate.' > 365 THEN 1 ELSE 0 END) AS bucket_over_365')
            ->from('signalement_relance_state', 'relance_state')
            ->innerJoin('relance_state', 'signalement', 'signalement', 'signalement.id = relance_state.signalement_id')
            ->where('relance_state.relance_context = :context')
            ->groupBy('relance_state.next_relance_type')
            ->setParameter('context', RelanceContext::FEEDBACK_USAGER->value)
            ->setParameter('referenceAt', $referenceAt, Types::DATETIME_IMMUTABLE);

        RelanceStatisticsCriteria::applyEligibilityParameters($queryBuilder);
        RelanceStatisticsCriteria::applyFilters($queryBuilder, $filters);

        $rows = $queryBuilder->executeQuery()->fetchAllAssociative();
        $byType = [];
        foreach (RelanceType::cases() as $type) {
            $byType[$type->value] = ['total' => 0, 'toSend' => 0];
        }

        $tracked = 0;
        $toSend = 0;
        $upcoming = 0;
        $overdueIneligible = 0;
        $undefinedDeadline = 0;
        $delayDaysSum = 0;
        $delayCount = 0;
        $delayBuckets = [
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
            $tracked += $totalForType;
            $toSend += $toSendForType;
            $upcoming += (int) $row['upcoming_count'];
            $overdueIneligible += (int) $row['overdue_ineligible_count'];
            $undefinedDeadline += (int) $row['undefined_count'];
            $delayDaysSum += (int) $row['delay_days_sum'];
            $delayCount += (int) $row['delay_count'];
            $delayBuckets['under7'] += (int) $row['bucket_under_7'];
            $delayBuckets['days7to30'] += (int) $row['bucket_7_to_30'];
            $delayBuckets['days31to90'] += (int) $row['bucket_31_to_90'];
            $delayBuckets['days91to180'] += (int) $row['bucket_91_to_180'];
            $delayBuckets['days181to365'] += (int) $row['bucket_181_to_365'];
            $delayBuckets['over365'] += (int) $row['bucket_over_365'];
        }

        return [
            'tracked' => $tracked,
            'toSend' => $toSend,
            'upcoming' => $upcoming,
            'overdueIneligible' => $overdueIneligible,
            'undefinedDeadline' => $undefinedDeadline,
            'averageDelayDays' => 0 < $delayCount ? $delayDaysSum / $delayCount : null,
            'byType' => $byType,
            'delayBuckets' => $delayBuckets,
        ];
    }
}
