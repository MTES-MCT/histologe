<?php

namespace App\Tests\Functional\Service\HealthCheck;

use App\Service\HealthCheck\HealthCheckTask;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Scheduler\Schedule;
use Symfony\Component\Scheduler\Trigger\PeriodicalTrigger;

#[CoversClass(HealthCheckTask::class)]
class HealthCheckTaskTest extends KernelTestCase
{
    public function testTaskIsRegisteredOnTheHourlyHealthCheckSchedule(): void
    {
        self::bootKernel();

        $schedule = self::getContainer()->get('scheduler.provider.health_check');

        self::assertInstanceOf(Schedule::class, $schedule);
        $messages = $schedule->getRecurringMessages();
        self::assertCount(1, $messages);

        $trigger = $messages[0]->getTrigger();
        self::assertInstanceOf(PeriodicalTrigger::class, $trigger);
        self::assertSame('every 1 hour', (string) $trigger);
    }
}
