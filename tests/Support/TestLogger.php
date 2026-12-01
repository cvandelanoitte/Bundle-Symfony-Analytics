<?php

declare(strict_types=1);

namespace Issl\AnalyticsBundle\Tests\Support;

use Psr\Log\AbstractLogger;

/**
 * Keeps what is logged, for the tests to read.
 */
final class TestLogger extends AbstractLogger
{
    /** @var list<string> "level: message" */
    public array $records = [];

    public function log($level, \Stringable|string $message, array $context = []): void
    {
        $this->records[] = (\is_scalar($level) ? (string) $level : '?').': '.$message;
    }
}
