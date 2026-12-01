<?php

declare(strict_types=1);

namespace Issl\AnalyticsBundle\Dashboard\Model;

/**
 * One of the app's own figures, beside the traffic's (recipes, tracks…),
 * given by a CounterProviderInterface.
 */
final readonly class Counter
{
    public function __construct(
        public string $label,
        public int $value,
        public ?string $hint = null,
    ) {
    }
}
