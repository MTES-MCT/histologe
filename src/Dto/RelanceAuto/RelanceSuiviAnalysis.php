<?php

namespace App\Dto\RelanceAuto;

final readonly class RelanceSuiviAnalysis
{
    /** @param list<list<RelanceSuiviEntry>> $suivisByDate */
    public function __construct(
        public array $suivisByDate,
        public \DateTimeImmutable $signalementCreatedAt,
        public ?\DateTimeImmutable $lastVisibleSuiviAt,
        public ?\DateTimeImmutable $lastRelanceAt,
        public ?\DateTimeImmutable $lastLoopReferenceAt,
        public bool $hasReachedLoop,
    ) {
    }
}
