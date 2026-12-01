<?php

declare(strict_types=1);

namespace Issl\AnalyticsBundle\Dashboard;

use Issl\AnalyticsBundle\Dashboard\Model\Counter;
use Issl\AnalyticsBundle\Dashboard\Model\DailySeries;
use Issl\AnalyticsBundle\Dashboard\Model\Dashboard;
use Issl\AnalyticsBundle\Dashboard\Model\Kpis;
use Issl\AnalyticsBundle\Dashboard\Model\Share;
use Issl\AnalyticsBundle\Dashboard\Model\SharePart;
use Issl\AnalyticsBundle\Traffic\TrafficClass;
use Psr\Clock\ClockInterface;

/**
 * Gathers what an admin analytics page shows, for a period of days ending
 * today (UTC): the app draws it.
 */
final readonly class AnalyticsDashboard
{
    /**
     * @param iterable<CounterProviderInterface> $counterProviders
     */
    public function __construct(
        private AnalyticsRepository $repository,
        private iterable $counterProviders,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @param int $days The period's length, today included (1 at least)
     */
    public function build(int $days): Dashboard
    {
        $days = max(1, $days);
        $since = $this->clock->now()->setTimezone(new \DateTimeZone('UTC'))->setTime(0, 0)->sub(new \DateInterval(\sprintf('P%dD', $days - 1)));
        $calendar = array_map(static fn (int $offset): \DateTimeImmutable => $since->add(new \DateInterval(\sprintf('P%dD', $offset))), range(0, $days - 1));

        $visits = $this->repository->dailyTraffic($since);
        $traffic = $this->series($calendar, $visits, ['human', 'bot', 'ai']);
        $audience = $this->series($calendar, $visits, ['page_views', 'visitors']);
        $signIns = $this->series($calendar, $this->repository->dailyAuthEvents($since), ['login', 'logout', 'login_failure']);
        $accounts = $this->series($calendar, $this->repository->dailyNewAccounts($since), ['accounts']);
        $kpis = new Kpis(
            accounts: $this->repository->countAccounts(),
            newAccounts: $accounts->total(),
            activeAccounts: $this->repository->countActiveAccounts($since),
            pageViews: $audience->total('page_views'),
            dailyVisitors: (int) round($audience->total('visitors') / $days),
            humanRequests: $traffic->total('human'),
            botRequests: $traffic->total('bot'),
            aiRequests: $traffic->total('ai'),
            logins: $signIns->total('login'),
            logouts: $signIns->total('logout'),
            failedLogins: $signIns->total('login_failure'),
            failedLoginSources: $this->repository->countFailedLoginSources($since),
        );

        return new Dashboard(
            days: $days,
            since: $since,
            kpis: $kpis,
            counters: $this->counters(),
            share: $this->share([TrafficClass::Human->value => $kpis->humanRequests, TrafficClass::Bot->value => $kpis->botRequests, TrafficClass::Ai->value => $kpis->aiRequests]),
            traffic: $traffic,
            audience: $audience,
            signIns: $signIns,
            accounts: $accounts,
            aiAgents: $this->repository->topAgents(TrafficClass::Ai, $since),
            bots: $this->repository->topAgents(TrafficClass::Bot, $since),
            topPages: $this->repository->topPages($since),
            notFound: $this->repository->topNotFound($since),
            referrers: $this->repository->topReferrers($since),
            browsers: $this->repository->topBrowsers($since),
            systems: $this->repository->topSystems($since),
            devices: $this->repository->topDevices($since),
            statuses: $this->repository->statusClasses($since),
            recentEvents: $this->repository->recentAuthEvents($since),
        );
    }

    /**
     * @param list<\DateTimeImmutable>            $calendar
     * @param array<string, array<string, mixed>> $rows     By day (Y-m-d); a day without any is absent
     * @param list<string>                        $keys
     */
    private function series(array $calendar, array $rows, array $keys): DailySeries
    {
        $values = [];
        foreach ($keys as $key) {
            $values[$key] = array_map(static function (\DateTimeImmutable $day) use ($rows, $key): int {
                $value = $rows[$day->format('Y-m-d')][$key] ?? 0;

                return is_numeric($value) ? (int) $value : 0;
            }, $calendar);
        }

        return new DailySeries($calendar, $values);
    }

    /**
     * @param array<string, int> $counts Per traffic class
     */
    private function share(array $counts): Share
    {
        $total = array_sum($counts);
        $parts = [];
        foreach ($counts as $class => $count) {
            $parts[] = new SharePart(TrafficClass::from($class), $count, $total > 0 ? round($count / $total * 100, 1) : 0.0);
        }

        return new Share($total, $parts);
    }

    /**
     * @return list<Counter>
     */
    private function counters(): array
    {
        $counters = [];
        foreach ($this->counterProviders as $provider) {
            foreach ($provider->counters() as $counter) {
                $counters[] = $counter;
            }
        }

        return $counters;
    }
}
