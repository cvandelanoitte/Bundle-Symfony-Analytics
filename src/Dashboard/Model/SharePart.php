<?php

declare(strict_types=1);

namespace Issl\AnalyticsBundle\Dashboard\Model;

use Issl\AnalyticsBundle\Traffic\TrafficClass;

/**
 * Humans, bots or AI: their requests and their share of all, in percent to
 * a tenth.
 */
final readonly class SharePart
{
    public function __construct(
        public TrafficClass $class,
        public int $count,
        public float $percent,
    ) {
    }
}
