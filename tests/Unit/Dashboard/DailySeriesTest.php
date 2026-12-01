<?php

declare(strict_types=1);

namespace Issl\AnalyticsBundle\Tests\Unit\Dashboard;

use Issl\AnalyticsBundle\Dashboard\Model\DailySeries;
use PHPUnit\Framework\TestCase;

final class DailySeriesTest extends TestCase
{
    public function testReadsAKeyAndSumsTheKeys(): void
    {
        $series = new DailySeries(
            [new \DateTimeImmutable('2026-11-30'), new \DateTimeImmutable('2026-12-01')],
            ['login' => [2, 3], 'logout' => [0, 1]],
        );

        self::assertSame([2, 3], $series->of('login'));
        self::assertSame([], $series->of('unknown'));
        self::assertSame(5, $series->total('login'));
        self::assertSame(0, $series->total('unknown'));
        self::assertSame(6, $series->total());
    }
}
