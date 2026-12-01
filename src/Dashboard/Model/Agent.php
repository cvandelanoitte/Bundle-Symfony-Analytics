<?php

declare(strict_types=1);

namespace Issl\AnalyticsBundle\Dashboard\Model;

/**
 * A bot or an AI agent: its requests in the period, and the last one (UTC).
 */
final readonly class Agent
{
    public function __construct(
        public string $name,
        public int $count,
        public \DateTimeImmutable $lastSeen,
    ) {
    }
}
