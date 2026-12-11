<?php

namespace App\Dto\RelanceAuto;

use App\Entity\Enum\SuiviCategory;

class RelanceSuiviEntry
{
    public function __construct(
        public readonly \DateTimeImmutable $signalementCreatedAt,
        public readonly ?\DateTimeImmutable $suiviCreatedAt,
        public readonly ?bool $visibleForUsager,
        public ?SuiviCategory $category,
    ) {
    }
}
