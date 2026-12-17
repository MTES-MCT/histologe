<?php

namespace App\Service\ListFilters;

use App\Entity\Enum\RelanceType;
use App\Entity\Territory;
use App\Service\Behaviour\SearchQueryTrait;

class SearchRelanceAuto
{
    use SearchQueryTrait;

    public const string ORDER_NEXT_RELANCE_DESC = 'nextRelanceAt-DESC';
    public const string ORDER_NEXT_RELANCE_ASC = 'nextRelanceAt-ASC';
    public const string ORDER_NB_RELANCES_DESC = 'nbRelances-DESC';
    public const string ORDER_NB_RELANCES_ASC = 'nbRelances-ASC';
    public const string ORDER_LAST_RELANCE_ASC = 'lastRelanceAt-ASC';
    public const string ORDER_LAST_RELANCE_DESC = 'lastRelanceAt-DESC';

    public const string DEFAULT_ORDER_TYPE = self::ORDER_NEXT_RELANCE_ASC;

    public const array ORDER_TYPES = [
        self::ORDER_NEXT_RELANCE_DESC,
        self::ORDER_NEXT_RELANCE_ASC,
        self::ORDER_NB_RELANCES_DESC,
        self::ORDER_NB_RELANCES_ASC,
        self::ORDER_LAST_RELANCE_ASC,
        self::ORDER_LAST_RELANCE_DESC,
    ];

    public ?Territory $territory = null;

    public ?RelanceType $nextRelanceType = null;

    /** @var string|null RelanceType value or "never" */
    public ?string $lastRelanceType = null;

    public string $deadlineStatus = 'all';

    public string $eligibility = 'eligible';

    public string $orderType = self::DEFAULT_ORDER_TYPE;
}
