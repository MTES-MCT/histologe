<?php

namespace App\Service\HealthCheck;

use App\Entity\Enum\HealthCheckScope;
use Symfony\Component\Scheduler\Attribute\AsPeriodicTask;

#[AsPeriodicTask('%env(HEALTH_CHECK_FREQUENCY)%', schedule: 'health_check')]
final readonly class HealthCheckTask
{
    public function __construct(
        private HealthCheckRunner $healthCheckRunner,
    ) {
    }

    public function __invoke(): void
    {
        $this->healthCheckRunner->run(HealthCheckScope::LOCAL);
    }
}
