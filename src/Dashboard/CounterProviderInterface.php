<?php

declare(strict_types=1);

namespace Issl\AnalyticsBundle\Dashboard;

use Issl\AnalyticsBundle\Dashboard\Model\Counter;

/**
 * The app's own figures for its analytics page (recipes, tracks…). A service
 * implementing it is picked up by autoconfiguration; the counters come in
 * the order of the services, then of each one's list.
 */
interface CounterProviderInterface
{
    /**
     * @return iterable<Counter>
     */
    public function counters(): iterable;
}
