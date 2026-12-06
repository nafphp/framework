<?php

declare(strict_types=1);

namespace Tests\Unit;

use Naf\Support\Stopwatch;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class StopwatchTest extends TestCase
{
    protected function tearDown(): void
    {
        Stopwatch::reset();
    }

    public function testNamedStopwatchStartAndStop(): void
    {
        self::assertFalse(Stopwatch::has('metric'));

        Stopwatch::start('metric');
        self::assertTrue(Stopwatch::has('metric'));

        $elapsed = Stopwatch::stop('metric');
        self::assertFalse(Stopwatch::has('metric'));
        self::assertMatchesRegularExpression('/^\d+\.\d{5}$/', $elapsed);
    }

    public function testAnonymousStopwatchWhenSingleTimerIsActive(): void
    {
        Stopwatch::start();
        $elapsed = Stopwatch::stop();

        self::assertMatchesRegularExpression('/^\d+\.\d{5}$/', $elapsed);
    }

    public function testDuplicateStartThrowsRuntimeException(): void
    {
        Stopwatch::start('dup');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Stopwatch already started.');
        Stopwatch::start('dup');
    }

    public function testStoppingUnstartedTimerThrowsRuntimeException(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Stopwatch not started.');
        Stopwatch::stop('missing');
    }

    public function testResetCanTargetOneTimerAndZeroIsAValidId(): void
    {
        Stopwatch::start('0');
        Stopwatch::start('other');
        Stopwatch::reset('other');

        self::assertFalse(Stopwatch::has('other'));
        Stopwatch::stop('0');
        self::assertFalse(Stopwatch::has('0'));
    }
}
