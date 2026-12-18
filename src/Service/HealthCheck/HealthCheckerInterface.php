<?php

namespace App\Service\HealthCheck;

use App\Entity\Enum\HealthCheckScope;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

#[AutoconfigureTag('app.health_checker')]
interface HealthCheckerInterface
{
    public function getName(): string;

    public function getScope(): HealthCheckScope;

    public function check(): void;

    public function getVersion(): ?string;
}
