<?php

namespace App\Dto;

use App\Entity\Enum\RelanceType;
use App\Entity\Territory;

class RelanceStatisticsFilters
{
    public ?Territory $territory = null;

    public ?RelanceType $nextRelanceType = null;

    /** @var string|null RelanceType value or "never" */
    public ?string $lastRelanceType = null;

    public string $deadlineStatus = 'all';

    public string $eligibility = 'all';
}
