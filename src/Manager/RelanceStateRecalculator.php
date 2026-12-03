<?php

namespace App\Manager;

use App\Dto\RelanceAuto\RelanceSuiviAnalysis;
use App\Dto\RelanceAuto\RelanceSuiviEntry;
use App\Entity\Enum\RelanceContext;
use App\Entity\Enum\RelanceType;
use App\Entity\Enum\SuiviCategory;
use App\Entity\Signalement;
use App\Entity\SignalementRelanceState;
use App\Entity\Suivi;
use App\Repository\Query\RelanceAuto\RelanceSuiviQuery;
use App\Repository\SignalementRelanceStateRepository;
use Doctrine\ORM\EntityManagerInterface;

class RelanceStateRecalculator
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly SignalementRelanceStateRepository $signalementRelanceStateRepository,
        private readonly RelanceSuiviQuery $historyQuery,
    ) {
    }

    /**
     * Le signalement et l'historique existant doivent être en base ; les nouvelles entrées sont fournies via $pendingSuivis.
     *
     * @param list<Suivi> $pendingSuivis
     */
    public function recalculate(Signalement $signalement, array $pendingSuivis = []): SignalementRelanceState
    {
        $historyEntries = $this->getHistory($signalement, $pendingSuivis);
        $analysis = $this->analyzeHistory($historyEntries);
        [$type, $referenceAt] = $this->determineNextRelance($analysis);

        return $this->updateState($signalement, $type, $referenceAt, $analysis->lastRelanceAt, $analysis->lastRelanceType);
    }

    /**
     * @param list<Suivi> $pendingSuivis
     *
     * @return non-empty-list<RelanceSuiviEntry>
     */
    private function getHistory(Signalement $signalement, array $pendingSuivis): array
    {
        $id = $signalement->getId();
        if (null === $id) {
            throw new \InvalidArgumentException('Le signalement doit être persisté avant le recalcul.');
        }

        $historyEntries = $this->historyQuery->findForSignalement($id);
        if ([] === $historyEntries) {
            throw new \InvalidArgumentException('Le signalement doit être présent en base avant le recalcul.');
        }

        $signalementCreatedAt = $historyEntries[0]->signalementCreatedAt;
        foreach ($pendingSuivis as $suivi) {
            if ($suivi->getSignalement() !== $signalement) {
                throw new \InvalidArgumentException('Tous les suivis en attente doivent appartenir au signalement recalculé.');
            }
            if (null !== $suivi->getId()) {
                throw new \InvalidArgumentException('Les suivis en attente ne doivent pas être persistés.');
            }
            if (!$suivi->getIsVisibleForUsager() && SuiviCategory::ASK_FEEDBACK_SENT !== $suivi->getCategory()) {
                continue;
            }

            $suiviCreatedAt = $suivi->getCreatedAt();
            $historyEntries[] = new RelanceSuiviEntry(
                $signalementCreatedAt,
                $suiviCreatedAt->setTimestamp($suiviCreatedAt->getTimestamp()),
                $suivi->getIsVisibleForUsager(),
                $suivi->getCategory()->value,
            );
        }

        usort($historyEntries, static function (RelanceSuiviEntry $left, RelanceSuiviEntry $right): int {
            if (null === $left->suiviCreatedAt) {
                return null === $right->suiviCreatedAt ? 0 : -1;
            }
            if (null === $right->suiviCreatedAt) {
                return 1;
            }

            return $left->suiviCreatedAt <=> $right->suiviCreatedAt;
        });

        return $historyEntries;
    }

    /** @param non-empty-list<RelanceSuiviEntry> $historyEntries */
    private function analyzeHistory(array $historyEntries): RelanceSuiviAnalysis
    {
        $lastVisibleSuiviAt = null;
        $lastRelanceAt = null;
        $lastRelanceType = null;
        $lastLoopReferenceAt = null;
        // Un cycle regroupe les relances entre deux suivis visibles ; le cycle 0 précède le premier suivi visible.
        $relanceCountInCycle = 0;
        $hasReachedLoop = false;
        $suivisByDate = $this->groupSuivisByDate($historyEntries);
        foreach ($suivisByDate as $suivisAtSameDate) {
            $date = $suivisAtSameDate[0]->suiviCreatedAt;
            // La fenêtre SQL attribue toutes les lignes simultanées au cycle après les suivis visibles de cette date.
            foreach ($suivisAtSameDate as $entry) {
                if ($entry->visibleForUsager) {
                    $relanceCountInCycle = 0;
                    $lastVisibleSuiviAt = $date;
                    $lastLoopReferenceAt = $date;
                }
            }
            foreach ($suivisAtSameDate as $entry) {
                if (SuiviCategory::ASK_FEEDBACK_SENT->value === $entry->category) {
                    $lastRelanceAt = $date;
                    $lastLoopReferenceAt = $date;
                    ++$relanceCountInCycle;
                    $lastRelanceType = match (true) {
                        $hasReachedLoop => RelanceType::RELANCE_LOOP,
                        1 === $relanceCountInCycle => RelanceType::RELANCE_1,
                        2 === $relanceCountInCycle => RelanceType::RELANCE_2,
                        default => RelanceType::RELANCE_3,
                    };
                    $hasReachedLoop = $hasReachedLoop || $relanceCountInCycle >= Suivi::NB_ASK_FEEDBACK_LOOP_THRESHOLD;
                }
            }
        }

        return new RelanceSuiviAnalysis(
            $suivisByDate,
            $historyEntries[0]->signalementCreatedAt,
            $lastVisibleSuiviAt,
            $lastRelanceAt,
            $lastRelanceType,
            $lastLoopReferenceAt,
            $hasReachedLoop,
        );
    }

    /**
     * @param list<RelanceSuiviEntry> $historyEntries
     *
     * @return list<list<RelanceSuiviEntry>>
     */
    private function groupSuivisByDate(array $historyEntries): array
    {
        $suivisByDate = [];
        foreach ($historyEntries as $entry) {
            if (null !== $entry->suiviCreatedAt) {
                $suivisByDate[$entry->suiviCreatedAt->format('Y-m-d H:i:s')][] = $entry;
            }
        }

        return array_values($suivisByDate);
    }

    /** @return array{RelanceType, ?\DateTimeImmutable} */
    private function determineNextRelance(RelanceSuiviAnalysis $analysis): array
    {
        if ($analysis->hasReachedLoop) {
            return [RelanceType::RELANCE_LOOP, $analysis->lastLoopReferenceAt];
        }

        $referenceAt = $analysis->lastVisibleSuiviAt ?? $analysis->signalementCreatedAt;
        $relanceDates = $this->findRelanceDatesAfter($analysis->suivisByDate, $referenceAt);
        if (null !== $analysis->lastVisibleSuiviAt && 1 === count($relanceDates)) {
            return [RelanceType::RELANCE_2, $relanceDates[0]];
        }
        if (2 === count($relanceDates)) {
            return [RelanceType::RELANCE_3, $relanceDates[1]];
        }
        if (null !== $analysis->lastVisibleSuiviAt && (null === $analysis->lastRelanceAt || $analysis->lastRelanceAt < $analysis->lastVisibleSuiviAt)) {
            return [RelanceType::RELANCE_1, $analysis->lastVisibleSuiviAt];
        }

        return [RelanceType::RELANCE_1, null];
    }

    /**
     * @param list<list<RelanceSuiviEntry>> $suivisByDate
     *
     * @return list<\DateTimeImmutable>
     */
    private function findRelanceDatesAfter(array $suivisByDate, \DateTimeImmutable $referenceAt): array
    {
        $relanceDates = [];
        foreach ($suivisByDate as $suivisAtSameDate) {
            $date = $suivisAtSameDate[0]->suiviCreatedAt;
            if ($date <= $referenceAt) {
                continue;
            }
            foreach ($suivisAtSameDate as $entry) {
                if (SuiviCategory::ASK_FEEDBACK_SENT->value === $entry->category) {
                    $relanceDates[] = $date;
                }
            }
        }

        return $relanceDates;
    }

    /**
     * @throws \DateMalformedStringException
     */
    private function updateState(Signalement $signalement, RelanceType $relanceType, ?\DateTimeImmutable $referenceAt, ?\DateTimeImmutable $lastRelanceAt, ?RelanceType $lastRelanceType): SignalementRelanceState
    {
        $signalementRelanceState = $this->signalementRelanceStateRepository->findOneBy([
            'signalement' => $signalement,
            'relanceContext' => RelanceContext::FEEDBACK_USAGER,
        ]);
        if (null === $signalementRelanceState) {
            $signalementRelanceState = new SignalementRelanceState($signalement, $relanceType, RelanceContext::FEEDBACK_USAGER);
            $this->entityManager->persist($signalementRelanceState);
        }
        $signalementRelanceState
            ->setNextRelanceType($relanceType)
            ->setNextRelanceAt($referenceAt?->modify(sprintf('+%d days', $relanceType->getDelayInDays())))
            ->setLastRelanceAt($lastRelanceAt)
            ->setLastRelanceType($lastRelanceType);

        return $signalementRelanceState;
    }
}
