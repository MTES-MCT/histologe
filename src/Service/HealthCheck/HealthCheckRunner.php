<?php

namespace App\Service\HealthCheck;

use App\Entity\Enum\HealthCheckScope;
use App\Entity\Enum\HealthCheckStatus;
use App\Entity\HealthCheckResult;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

class HealthCheckRunner
{
    /**
     * @param iterable<HealthCheckerInterface> $healthCheckers
     */
    public function __construct(
        #[AutowireIterator('app.health_checker')] private readonly iterable $healthCheckers,
        private readonly EntityManagerInterface $entityManager,
        #[Autowire('%env(default:health_check_default_container:CONTAINER)%')]
        private readonly string $containerName,
    ) {
    }

    /**
     * @return list<HealthCheckResult>
     *
     * @throws \DateMalformedStringException
     */
    public function run(HealthCheckScope $healthCheckScope): array
    {
        $healthCheckResults = [];

        foreach ($this->healthCheckers as $healthChecker) {
            if ($healthCheckScope !== $healthChecker->getScope()) {
                continue;
            }

            $startedAt = hrtime(true);
            $status = HealthCheckStatus::UP;
            $message = null;

            try {
                $healthChecker->check();
            } catch (\Throwable $exception) {
                $status = HealthCheckStatus::DOWN;
                $message = $exception->getMessage();
            }

            $durationMs = (int) ((hrtime(true) - $startedAt) / 1_000_000);
            $version = null;

            if (HealthCheckStatus::UP === $status) {
                $version = $this->getVersion($healthChecker);
            }

            $healthCheckResult = new HealthCheckResult()
                ->setService($healthChecker->getName())
                ->setScope($healthCheckScope)
                ->setStatus($status)
                ->setVersion($version)
                ->setContainer($this->containerName)
                ->setDurationMs($durationMs)
                ->setMessage($message);

            $this->entityManager->persist($healthCheckResult);
            $healthCheckResults[] = $healthCheckResult;
        }

        if ([] !== $healthCheckResults) {
            $this->entityManager->flush();
        }

        return $healthCheckResults;
    }

    private function getVersion(HealthCheckerInterface $healthChecker): ?string
    {
        try {
            $version = $healthChecker->getVersion();
        } catch (\Throwable) {
            $version = null;
        }

        return $version;
    }
}
