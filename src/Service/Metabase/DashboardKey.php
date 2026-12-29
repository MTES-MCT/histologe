<?php

namespace App\Service\Metabase;

enum DashboardKey: int
{
    public const int DASHBOARD_BO_DEFAULT_TAB = 33;
    public const int DASHBOARD_BO_AGENT_DEFAULT_TAB = 53;

    case DASHBOARD_BO = 30;
    case DASHBOARD_BO_AGENT = 67;

    public function label(): string
    {
        return match ($this) {
            self::DASHBOARD_BO => 'Dashboard BO',
            self::DASHBOARD_BO_AGENT => 'Dashboard BO Agent',
        };
    }

    public function getDefaultTab(): int
    {
        return match ($this) {
            self::DASHBOARD_BO => self::DASHBOARD_BO_DEFAULT_TAB,
            self::DASHBOARD_BO_AGENT => self::DASHBOARD_BO_AGENT_DEFAULT_TAB,
        };
    }
}
