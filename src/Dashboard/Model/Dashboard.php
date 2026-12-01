<?php

declare(strict_types=1);

namespace Issl\AnalyticsBundle\Dashboard\Model;

/**
 * Everything an admin analytics page shows, for a period of days ending
 * today (UTC). The series' keys:
 *
 * - traffic: "human", "bot", "ai" (requests);
 * - audience: "page_views", "visitors" (humans);
 * - signIns: "login", "logout", "login_failure";
 * - accounts: "accounts" (new ones).
 */
final readonly class Dashboard
{
    /**
     * @param \DateTimeImmutable $since        The first day, at midnight UTC
     * @param list<Counter>      $counters     The app's own figures
     * @param list<Agent>        $aiAgents     The most active first
     * @param list<Agent>        $bots         The most active first
     * @param list<Ranked>       $topPages     Humans' page views, by path
     * @param list<Ranked>       $notFound     The paths answered 404
     * @param list<Ranked>       $referrers    Humans coming from another site, by its host
     * @param list<Ranked>       $browsers     Of the humans' page views
     * @param list<Ranked>       $systems      Of the humans' page views
     * @param list<Ranked>       $devices      Of the humans' page views
     * @param list<Ranked>       $statuses     Every request, by status class ("2xx"…)
     * @param list<AuthEventRow> $recentEvents The latest sign-ins and sign-outs, the latest first
     */
    public function __construct(
        public int $days,
        public \DateTimeImmutable $since,
        public Kpis $kpis,
        public array $counters,
        public Share $share,
        public DailySeries $traffic,
        public DailySeries $audience,
        public DailySeries $signIns,
        public DailySeries $accounts,
        public array $aiAgents,
        public array $bots,
        public array $topPages,
        public array $notFound,
        public array $referrers,
        public array $browsers,
        public array $systems,
        public array $devices,
        public array $statuses,
        public array $recentEvents,
    ) {
    }
}
