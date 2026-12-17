<?php

namespace App\Dto\RelanceAuto;

use App\Entity\Enum\RelanceType;

final readonly class RelanceSuiviAnalysis
{
    /** @param list<list<RelanceSuiviEntry>> $suivisByDate */
    public function __construct(
        public array $suivisByDate,
        public \DateTimeImmutable $signalementCreatedAt,
        public ?\DateTimeImmutable $lastVisibleSuiviAt,
        public ?\DateTimeImmutable $lastRelanceAt,
        public ?RelanceType $lastRelanceType,
        public ?\DateTimeImmutable $lastLoopReferenceAt,
        public bool $hasReachedLoop,
        public int $nbRelances,
        public ?\DateTimeImmutable $firstRelanceAt,
    ) {
    }
}
