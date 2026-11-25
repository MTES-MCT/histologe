<?php

namespace App\Dto\RelanceAuto;

use App\Entity\Enum\RelanceType;

readonly class NextRelance
{
    public function __construct(
        public RelanceType $type,
        public ?\DateTimeImmutable $nextRelanceAt,
    ) {
    }
}
