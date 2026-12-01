<?php

declare(strict_types=1);

namespace Issl\AnalyticsBundle\Dashboard\Model;

/**
 * The requests of the period, split into humans, bots and AI, in this order.
 */
final readonly class Share
{
    /**
     * @param list<SharePart> $parts
     */
    public function __construct(
        public int $total,
        public array $parts,
    ) {
    }
}
