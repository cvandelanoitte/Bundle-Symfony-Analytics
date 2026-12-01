<?php

declare(strict_types=1);

namespace Issl\AnalyticsBundle\Dashboard\Model;

/**
 * The headline figures of the period.
 */
final readonly class Kpis
{
    /**
     * @param int $accounts           Every account
     * @param int $newAccounts        Created in the period
     * @param int $activeAccounts     Seen in the period, signed in
     * @param int $pageViews          Humans' page views, signed in or not
     * @param int $dailyVisitors      Humans a day, on average: a visitor is not followed from day to day
     * @param int $failedLoginSources Daily visitors behind the failed sign-ins
     */
    public function __construct(
        public int $accounts,
        public int $newAccounts,
        public int $activeAccounts,
        public int $pageViews,
        public int $dailyVisitors,
        public int $humanRequests,
        public int $botRequests,
        public int $aiRequests,
        public int $logins,
        public int $logouts,
        public int $failedLogins,
        public int $failedLoginSources,
    ) {
    }
}
