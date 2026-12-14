<?php

namespace App\Service\RelanceAuto;

use App\Dto\RelanceAuto\NextRelance;
use App\Dto\RelanceAuto\RelanceSuiviAnalysis;
use App\Dto\RelanceAuto\RelanceSuiviEntry;
use App\Entity\Enum\RelanceContext;
use App\Entity\Enum\RelanceType;
use App\Entity\Enum\SuiviCategory;
use App\Entity\Signalement;
use App\Entity\SignalementRelanceState;
use App\Entity\Suivi;
use App\Repository\Query\RelanceAuto\RelanceAutoUsagerQuery;
use App\Repository\SignalementRelanceStateRepository;
use Doctrine\ORM\EntityManagerInterface;

class RelanceStateCalculator
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly SignalementRelanceStateRepository $signalementRelanceStateRepository,
        private readonly RelanceAutoUsagerQuery $relanceAutoUsagerQuery,
    ) {
    }

    /**
     * @throws \DateMalformedStringException
     */
    public function calculate(Signalement $signalement): SignalementRelanceState
    {
        $relanceSuiviEntries = $this->getRelanceSuiviEntries($signalement);
        $relanceSuiviAnalysis = $this->analyzeRelanceSuiviEntries($relanceSuiviEntries);
        $nextRelance = $this->determineNextRelance($relanceSuiviAnalysis);

        return $this->updateState(
            $signalement,
            $nextRelance->type,
            $nextRelance->nextRelanceAt,
            $relanceSuiviAnalysis->lastRelanceAt,
            $relanceSuiviAnalysis->lastRelanceType,
            $relanceSuiviAnalysis->nbRelances,
            $relanceSuiviAnalysis->firstRelanceAt,
        );
    }

    /**
     * @return non-empty-list<RelanceSuiviEntry>
     */
    private function getRelanceSuiviEntries(Signalement $signalement): array
    {
        $id = $signalement->getId();
        if (null === $id) {
            throw new \InvalidArgumentException('Le signalement doit être persisté avant le recalcul.');
        }

        $relanceSuiviEntries = $this->relanceAutoUsagerQuery->findForSignalement($id);
        if ([] === $relanceSuiviEntries) {
            throw new \InvalidArgumentException('Le signalement doit être présent en base avant le recalcul.');
        }

        return $relanceSuiviEntries;
    }

    /** @param non-empty-list<RelanceSuiviEntry> $relanceSuiviEntries */
    private function analyzeRelanceSuiviEntries(array $relanceSuiviEntries): RelanceSuiviAnalysis
    {
        $lastVisibleSuiviAt = null;
        $lastRelanceAt = null;
        $lastRelanceType = null;
        $lastLoopReferenceAt = null;
        // Un cycle regroupe les relances entre deux suivis visibles ; le cycle 0 précède le premier suivi visible.
        $relanceCountInCycle = 0;
        $nbRelances = 0;
        $firstRelanceAt = null;
        $hasReachedLoop = false;
        $suivisByDate = $this->groupSuivisByDate($relanceSuiviEntries);
        foreach ($suivisByDate as $suivisAtSameDate) {
            $suiviCreatedAt = $suivisAtSameDate[0]->suiviCreatedAt;
            // Si un suivi visible par l’usager et des relances ont le même horodatage,
            // le suivi ouvre un nouveau cycle, on remet le compteur du cycle à zéro avant de compter ces relances.
            // On traite d’abord le suivi visible pour ouvrir le nouveau cycle,
            // puis on compte les relances envoyées à ce même instant.
            foreach ($suivisAtSameDate as $suiviAtSameDate) {
                if ($suiviAtSameDate->visibleForUsager) {
                    $relanceCountInCycle = 0;
                    $lastVisibleSuiviAt = $suiviCreatedAt;
                    $lastLoopReferenceAt = $suiviCreatedAt;

                    break;
                }
            }
            foreach ($suivisAtSameDate as $suiviAtSameDate) {
                if (SuiviCategory::ASK_FEEDBACK_SENT === $suiviAtSameDate->category) {
                    $lastRelanceAt = $suiviCreatedAt;
                    $lastLoopReferenceAt = $suiviCreatedAt;
                    ++$nbRelances;
                    $firstRelanceAt ??= $suiviCreatedAt;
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
            $relanceSuiviEntries[0]->signalementCreatedAt,
            $lastVisibleSuiviAt,
            $lastRelanceAt,
            $lastRelanceType,
            $lastLoopReferenceAt,
            $hasReachedLoop,
            $nbRelances,
            $firstRelanceAt,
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

    private function determineNextRelance(RelanceSuiviAnalysis $relanceSuiviAnalysis): NextRelance
    {
        if ($relanceSuiviAnalysis->hasReachedLoop) {
            return new NextRelance(RelanceType::RELANCE_LOOP, $relanceSuiviAnalysis->lastLoopReferenceAt);
        }

        $cycleStartAt = $relanceSuiviAnalysis->lastVisibleSuiviAt ?? $relanceSuiviAnalysis->signalementCreatedAt;
        $sentRelanceDates = $this->findSentRelanceDatesAfter($relanceSuiviAnalysis->suivisByDate, $cycleStartAt);
        if (null !== $relanceSuiviAnalysis->lastVisibleSuiviAt && 1 === count($sentRelanceDates)) {
            return new NextRelance(RelanceType::RELANCE_2, $sentRelanceDates[0]);
        }
        if (2 === count($sentRelanceDates)) {
            return new NextRelance(RelanceType::RELANCE_3, $sentRelanceDates[1]);
        }
        if (null !== $relanceSuiviAnalysis->lastVisibleSuiviAt
            && (null === $relanceSuiviAnalysis->lastRelanceAt || $relanceSuiviAnalysis->lastRelanceAt < $relanceSuiviAnalysis->lastVisibleSuiviAt)
        ) {
            return new NextRelance(RelanceType::RELANCE_1, $relanceSuiviAnalysis->lastVisibleSuiviAt);
        }

        return new NextRelance(RelanceType::RELANCE_1, null);
    }

    /**
     * @param list<list<RelanceSuiviEntry>> $suivisByDate
     *
     * @return list<\DateTimeImmutable>
     */
    private function findSentRelanceDatesAfter(array $suivisByDate, \DateTimeImmutable $cycleStartAt): array
    {
        $relanceDates = [];
        foreach ($suivisByDate as $suivisAtSameDate) {
            $suiviCreatedAt = $suivisAtSameDate[0]->suiviCreatedAt;
            if ($suiviCreatedAt <= $cycleStartAt) {
                continue;
            }
            foreach ($suivisAtSameDate as $entry) {
                if (SuiviCategory::ASK_FEEDBACK_SENT === $entry->category) {
                    $relanceDates[] = $suiviCreatedAt;
                }
            }
        }

        return $relanceDates;
    }

    /**
     * @throws \DateMalformedStringException
     */
    private function updateState(
        Signalement $signalement,
        RelanceType $relanceType,
        ?\DateTimeImmutable $referenceAt,
        ?\DateTimeImmutable $lastRelanceAt,
        ?RelanceType $lastRelanceType,
        int $nbRelances,
        ?\DateTimeImmutable $firstRelanceAt,
    ): SignalementRelanceState {
        $signalementRelanceState = $this->signalementRelanceStateRepository->findOneBy([
            'signalement' => $signalement,
            'relanceContext' => RelanceContext::FEEDBACK_USAGER,
        ]);
        if (null === $signalementRelanceState) {
            $signalementRelanceState = new SignalementRelanceState(
                $signalement,
                $relanceType,
                RelanceContext::FEEDBACK_USAGER
            );
            $this->entityManager->persist($signalementRelanceState);
        }
        $signalementRelanceState
            ->setNextRelanceType($relanceType)
            ->setNextRelanceAt($referenceAt?->modify(sprintf('+%d days', $relanceType->getDelayInDays())))
            ->setLastRelanceAt($lastRelanceAt)
            ->setLastRelanceType($lastRelanceType)
            ->setNbRelances($nbRelances)
            ->setFirstRelanceAt($firstRelanceAt);

        return $signalementRelanceState;
    }
}
