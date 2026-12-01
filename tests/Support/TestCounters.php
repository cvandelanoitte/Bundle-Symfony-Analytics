<?php

declare(strict_types=1);

namespace Issl\AnalyticsBundle\Tests\Support;

use Issl\AnalyticsBundle\Dashboard\CounterProviderInterface;
use Issl\AnalyticsBundle\Dashboard\Model\Counter;

/**
 * An app's own figures, picked up by autoconfiguration.
 */
final class TestCounters implements CounterProviderInterface
{
    public function counters(): iterable
    {
        yield new Counter('Recipes', 12, 'public and private');
        yield new Counter('Ingredients', 40);
    }
}
