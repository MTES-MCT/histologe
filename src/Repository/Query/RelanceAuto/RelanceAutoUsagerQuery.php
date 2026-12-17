<?php

namespace App\Repository\Query\RelanceAuto;

use App\Dto\RelanceAuto\RelanceSuiviEntry;
use App\Entity\Enum\RelanceContext;
use App\Entity\Enum\RelanceType;
use App\Entity\Enum\SignalementStatus;
use App\Entity\Enum\SuiviCategory;
use App\Entity\Signalement;
use App\Entity\SignalementRelanceState;
use App\Entity\Suivi;
use Doctrine\DBAL\Exception;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;

class RelanceAutoUsagerQuery
{
    public function __construct(private readonly EntityManagerInterface $entityManager)
    {
    }

    /**
     * @return list<int>
     */
    public function findSignalementIdsToRelance(
        RelanceType $relanceType,
        \DateTimeImmutable $referenceAt,
        int $limit,
    ): array {
        $signalementIds = $this->entityManager->createQueryBuilder()
            ->from(SignalementRelanceState::class, 'relance_state')
            ->innerJoin('relance_state.signalement', 'signalement')
            ->select('signalement.id')
            ->where('relance_state.relanceContext = :relanceContext')
            ->andWhere('relance_state.nextRelanceType = :relanceType')
            ->andWhere('relance_state.nextRelanceAt < :referenceAt')
            ->andWhere('signalement.statut = :activeStatus')
            ->andWhere('signalement.isImported = :isImported')
            ->andWhere('(signalement.isLogementVacant IS NULL OR signalement.isLogementVacant = :isNotVacant)')
            ->andWhere('(signalement.isUsagerAbandonProcedure IS NULL OR signalement.isUsagerAbandonProcedure = :hasNoAbandonRequest)')
            ->setParameter('relanceContext', RelanceContext::FEEDBACK_USAGER->value)
            ->setParameter('relanceType', $relanceType->value)
            ->setParameter('referenceAt', $referenceAt, Types::DATETIME_IMMUTABLE)
            ->setParameter('activeStatus', SignalementStatus::ACTIVE->value)
            ->setParameter('isImported', false)
            ->setParameter('isNotVacant', false)
            ->setParameter('hasNoAbandonRequest', false)
            ->orderBy('relance_state.nextRelanceAt', 'ASC')
            ->addOrderBy('signalement.id', 'ASC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getSingleColumnResult();

        return array_values(array_map('intval', $signalementIds));
    }

    /**
     * @return list<RelanceSuiviEntry>
     */
    public function findForSignalement(int $signalementId): array
    {
        return $this->entityManager->createQueryBuilder()
            ->select(sprintf(
                'NEW %s(s.createdAt, su.createdAt, su.isVisibleForUsager, su.category)',
                RelanceSuiviEntry::class,
            ))
            ->from(Signalement::class, 's')
            ->leftJoin(
                Suivi::class,
                'su',
                'WITH',
                'su.signalement = s AND (su.isVisibleForUsager = :isVisibleForUsager OR su.category = :categoryAskFeedback)',
            )
            ->where('s.id = :id')
            ->setParameter('id', $signalementId)
            ->setParameter('isVisibleForUsager', true)
            ->setParameter('categoryAskFeedback', SuiviCategory::ASK_FEEDBACK_SENT->value)
            ->orderBy('su.createdAt')
            ->getQuery()
            ->getResult();
    }

    public function hasRelevantSuivis(int $signalementId): bool
    {
        return null !== $this->entityManager->createQueryBuilder()
                ->select('1')
                ->from(Suivi::class, 'suivi')
                ->where('IDENTITY(suivi.signalement) = :signalementId')
                ->andWhere('(suivi.isVisibleForUsager = :isVisibleForUsager OR suivi.category = :categoryAskFeedback)')
                ->setParameter('signalementId', $signalementId)
                ->setParameter('isVisibleForUsager', true)
                ->setParameter('categoryAskFeedback', SuiviCategory::ASK_FEEDBACK_SENT->value)
                ->setMaxResults(1)
                ->getQuery()
                ->getOneOrNullResult();
    }

    /**
     * @throws Exception
     */
    public function countSignalementsToRecalculate(): int
    {
        return (int) $this->createSignalementsToRecalculateQueryBuilder()
            ->select('COUNT(s.id)')
            ->getQuery()
            ->getSingleScalarResult();
    }

    /**
     * @return list<int>
     */
    public function findSignalementIdsToRecalculate(int $afterId, int $limit): array
    {
        /** @var list<int> $ids */
        $ids = $this->createSignalementsToRecalculateQueryBuilder()
            ->select('s.id')
            ->andWhere('s.id > :afterId')
            ->setParameter('afterId', $afterId)
            ->orderBy('s.id', \SortDirection::Ascending)
            ->setMaxResults($limit)
            ->getQuery()
            ->getSingleColumnResult();

        return $ids;
    }

    private function createSignalementsToRecalculateQueryBuilder(): QueryBuilder
    {
        $suiviQueryBuilder = $this->entityManager->createQueryBuilder()
            ->select('1')
            ->from(Suivi::class, 'su')
            ->where('su.signalement = s')
            ->andWhere('(su.isVisibleForUsager = :visibleForUsager OR su.category = :feedbackCategory)');

        $relanceStateQueryBuilder = $this->entityManager->createQueryBuilder()
            ->select('1')
            ->from(SignalementRelanceState::class, 'rs')
            ->where('rs.signalement = s')
            ->andWhere('rs.relanceContext = :relanceContext');

        $queryBuilder = $this->entityManager->createQueryBuilder();

        return $queryBuilder
            ->from(Signalement::class, 's')
            ->where('s.statut = :activeStatus')
            ->andWhere('s.isImported = :isImported')
            ->andWhere(
                $queryBuilder->expr()->orX(
                    $queryBuilder->expr()->exists($suiviQueryBuilder->getDQL()),
                    $queryBuilder->expr()->exists($relanceStateQueryBuilder->getDQL()),
                )
            )
            ->setParameter('activeStatus', SignalementStatus::ACTIVE->value)
            ->setParameter('isImported', false)
            ->setParameter('visibleForUsager', true)
            ->setParameter('feedbackCategory', SuiviCategory::ASK_FEEDBACK_SENT->value)
            ->setParameter('relanceContext', RelanceContext::FEEDBACK_USAGER->value);
    }
}
