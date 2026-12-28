<?php

namespace App\Service\HealthCheck;

use App\Entity\Enum\HealthCheckScope;
use Sineflow\ClamAV\Scanner;

class ClamAvHealthChecker implements HealthCheckerInterface
{
    public function __construct(
        private readonly Scanner $scanner,
    ) {
    }

    public function getName(): string
    {
        return 'ClamAV';
    }

    public function getScope(): HealthCheckScope
    {
        return HealthCheckScope::LOCAL;
    }

    public function check(): void
    {
        if (!$this->scanner->ping()) {
            throw new \RuntimeException('ClamAV is not responding.');
        }
    }

    public function getVersion(): ?string
    {
        return $this->scanner->version();
    }
}
