<?php

namespace App\Tests\Functional\Service\HealthCheck;

use App\Entity\Enum\HealthCheckScope;
use App\Service\HealthCheck\HealthCheckRunner;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

class HealthCheckRunnerTest extends KernelTestCase
{
    /**
     * @throws \DateMalformedStringException
     */
    public function testRunnerIsRegisteredAndReturnsEmptyWhenNoCheckerMatches(): void
    {
        self::bootKernel();

        $runner = self::getContainer()->get(HealthCheckRunner::class);

        self::assertInstanceOf(HealthCheckRunner::class, $runner);
        self::assertEmpty($runner->run(HealthCheckScope::REMOTE));
        self::assertNotEmpty($runner->run(HealthCheckScope::LOCAL));
    }
}
