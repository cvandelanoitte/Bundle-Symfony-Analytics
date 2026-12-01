<?php

declare(strict_types=1);

namespace Issl\AnalyticsBundle\Dashboard\Model;

/**
 * A line of a top 10: a path, a browser, a host… and its count.
 */
final readonly class Ranked
{
    public function __construct(
        public string $name,
        public int $count,
    ) {
    }
}
