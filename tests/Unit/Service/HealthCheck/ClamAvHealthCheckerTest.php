<?php

namespace App\Tests\Unit\Service\HealthCheck;

use App\Entity\Enum\HealthCheckScope;
use App\Service\HealthCheck\ClamAvHealthChecker;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Sineflow\ClamAV\Scanner;

#[CoversClass(ClamAvHealthChecker::class)]
class ClamAvHealthCheckerTest extends TestCase
{
    public function testReturnsClamAvAsServiceName(): void
    {
        $version = 'ClamAV 1.2.3/4567/Mon Jan 1 00:00:00 2024';

        $scanner = $this->createMock(Scanner::class);
        $scanner->expects($this->once())->method('version')->willReturn($version);
        $scanner->expects($this->once())->method('ping')->willReturn(true);
        $checker = new ClamAvHealthChecker($scanner);
        self::assertSame(HealthCheckScope::LOCAL, $checker->getScope());
        self::assertSame('ClamAV', $checker->getName());
        self::assertSame($version, $checker->getVersion());

        $checker->check();
    }

    public function testCheckThrowsWhenPingReturnsFalse(): void
    {
        $scanner = $this->createMock(Scanner::class);
        $scanner->expects($this->once())->method('ping')->willReturn(false);
        $checker = new ClamAvHealthChecker($scanner);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('ClamAV is not responding.');

        $checker->check();
    }

    public function testCheckPropagatesPingExceptions(): void
    {
        $exception = new \RuntimeException('Connection failed.');
        $scanner = $this->createMock(Scanner::class);
        $scanner->expects($this->once())->method('ping')->willThrowException($exception);
        $checker = new ClamAvHealthChecker($scanner);

        try {
            $checker->check();
            self::fail('Expected the ping exception to be propagated.');
        } catch (\RuntimeException $thrown) {
            self::assertSame($exception, $thrown);
        }
    }
}
