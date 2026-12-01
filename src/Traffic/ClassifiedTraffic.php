<?php

declare(strict_types=1);

namespace Issl\AnalyticsBundle\Traffic;

/**
 * A request sorted: its class, and the agent's name (the bot's, or the
 * browser's for a human, whose system and device are known too).
 */
final readonly class ClassifiedTraffic
{
    public function __construct(
        public TrafficClass $class,
        public string $agent,
        public ?string $os = null,
        public ?string $device = null,
    ) {
    }
}
