<?php

declare(strict_types=1);

namespace Issl\AnalyticsBundle\Tests\Functional;

use Doctrine\Persistence\ManagerRegistry;
use Issl\AnalyticsBundle\Dashboard\AnalyticsDashboard;
use Issl\AnalyticsBundle\Dashboard\AnalyticsRepository;
use Issl\AnalyticsBundle\Dashboard\Model\Agent;
use Issl\AnalyticsBundle\Dashboard\Model\AuthEventRow;
use Issl\AnalyticsBundle\Dashboard\Model\Counter;
use Issl\AnalyticsBundle\Dashboard\Model\Ranked;
use Issl\AnalyticsBundle\Dashboard\Model\SharePart;
use Issl\AnalyticsBundle\Dashboard\UserTable;
use Issl\AnalyticsBundle\Recording\AuthEventType;
use Issl\AnalyticsBundle\Tests\Support\Database;
use Issl\AnalyticsBundle\Tests\Support\Entity\TestUser;
use Issl\AnalyticsBundle\Tests\Support\TestKernel;
use Issl\AnalyticsBundle\Traffic\TrafficClass;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

/**
 * The figures of a period, from rows written as the recorder writes them.
 */
final class DashboardTest extends KernelTestCase
{
    use ClockSensitiveTrait;
    use Database;

    protected static function getKernelClass(): string
    {
        return TestKernel::class;
    }

    protected function setUp(): void
    {
        self::mockTime('2026-12-01 15:00:00');
        self::bootKernel();
        self::resetDatabase();
    }

    public function testGathersTheFiguresOfThePeriod(): void
    {
        $alice = self::user('alice', '2026-11-30 09:00:00');
        $bob = self::user('bob', '2025-06-01 09:00:00');
        $carol = self::user('carol', '2026-11-29 09:00:00');
        // Before the period: left out.
        self::visit('2026-11-28 23:59:59', 'human', 'Chrome', page: true, hash: 'old', path: '/old');
        self::authEvent('2026-11-28 23:00:00', 'login', 'old', $bob);
        // 29 November.
        self::visit('2026-11-29 08:00:00', 'human', 'Firefox', os: 'Linux', device: 'Desktop', page: true, hash: 'h1', path: '/tracks', referrer: 'duckduckgo.com', user: $alice);
        self::visit('2026-11-29 08:05:00', 'human', 'Firefox', os: 'Linux', device: 'Desktop', page: true, hash: 'h1', path: '/library', user: $alice);
        self::visit('2026-11-29 09:00:00', 'bot', 'Googlebot', hash: 'b1', path: '/');
        self::visit('2026-11-29 10:00:00', 'ai', 'GPTBot', hash: 'a1', path: '/');
        self::authEvent('2026-11-29 08:00:00', 'login', 'h1', $alice);
        // 30 November: nothing.
        // 1 December.
        self::visit('2026-12-01 07:00:00', 'human', 'Safari', os: 'iOS', device: 'Mobile', page: true, hash: 'h2', path: '/tracks', referrer: 'duckduckgo.com', user: $bob);
        self::visit('2026-12-01 07:01:00', 'human', 'Safari', os: 'iOS', device: 'Mobile', hash: 'h2', path: '/add/suggestions', user: $bob);
        self::visit('2026-12-01 07:30:00', 'human', 'Chrome', os: 'Windows', device: 'Desktop', page: true, hash: 'h3', path: '/tracks');
        self::visit('2026-12-01 09:00:00', 'ai', 'GPTBot', hash: 'a1', path: '/robots.txt', status: 404);
        self::visit('2026-12-01 10:00:00', 'ai', 'ClaudeBot', hash: 'a2', path: '/');
        self::visit('2026-12-01 11:00:00', 'bot', 'Vulnerability scanner', hash: 'b2', path: '/.env', status: 404);
        self::authEvent('2026-12-01 07:00:00', 'login', 'h2', $bob);
        self::authEvent('2026-12-01 08:00:00', 'logout', 'h2', $bob);
        self::authEvent('2026-12-01 08:30:00', 'login_failure', 'x1');
        self::authEvent('2026-12-01 08:31:00', 'login_failure', 'x1');
        self::authEvent('2026-12-01 08:40:00', 'login', 'h4', $carol);
        self::entityManager()->remove($carol);
        self::entityManager()->flush();

        $dashboard = self::dashboard()->build(3);

        self::assertSame(3, $dashboard->days);
        self::assertEquals(new \DateTimeImmutable('2026-11-29 00:00:00', new \DateTimeZone('UTC')), $dashboard->since);
        self::assertSame(['2026-11-29', '2026-11-30', '2026-12-01'], array_map(static fn (\DateTimeImmutable $day): string => $day->format('Y-m-d'), $dashboard->traffic->days));
        self::assertSame(['human' => [2, 0, 3], 'bot' => [1, 0, 1], 'ai' => [1, 0, 2]], $dashboard->traffic->values);
        self::assertSame(['page_views' => [2, 0, 2], 'visitors' => [1, 0, 2]], $dashboard->audience->values);
        self::assertSame(['login' => [1, 0, 2], 'logout' => [0, 0, 1], 'login_failure' => [0, 0, 2]], $dashboard->signIns->values);
        self::assertSame(['accounts' => [0, 1, 0]], $dashboard->accounts->values, 'Carol gone, Alice new');
        $kpis = $dashboard->kpis;
        self::assertSame(
            [2, 1, 2, 4, 1, 5, 2, 3, 3, 1, 2, 1],
            [$kpis->accounts, $kpis->newAccounts, $kpis->activeAccounts, $kpis->pageViews, $kpis->dailyVisitors, $kpis->humanRequests, $kpis->botRequests, $kpis->aiRequests, $kpis->logins, $kpis->logouts, $kpis->failedLogins, $kpis->failedLoginSources],
        );
        self::assertSame(10, $dashboard->share->total);
        self::assertEquals([new SharePart(TrafficClass::Human, 5, 50.0), new SharePart(TrafficClass::Bot, 2, 20.0), new SharePart(TrafficClass::Ai, 3, 30.0)], $dashboard->share->parts);
        self::assertEquals([new Agent('GPTBot', 2, self::utc('2026-12-01 09:00:00')), new Agent('ClaudeBot', 1, self::utc('2026-12-01 10:00:00'))], $dashboard->aiAgents);
        self::assertEquals([new Agent('Googlebot', 1, self::utc('2026-11-29 09:00:00')), new Agent('Vulnerability scanner', 1, self::utc('2026-12-01 11:00:00'))], $dashboard->bots);
        self::assertEquals([new Ranked('/tracks', 3), new Ranked('/library', 1)], $dashboard->topPages);
        self::assertEquals([new Ranked('/.env', 1), new Ranked('/robots.txt', 1)], $dashboard->notFound);
        self::assertEquals([new Ranked('duckduckgo.com', 2)], $dashboard->referrers);
        self::assertEquals([new Ranked('Firefox', 2), new Ranked('Chrome', 1), new Ranked('Safari', 1)], $dashboard->browsers, 'Of the page views, by count then name');
        self::assertEquals([new Ranked('Linux', 2), new Ranked('Windows', 1), new Ranked('iOS', 1)], $dashboard->systems);
        self::assertEquals([new Ranked('Desktop', 3), new Ranked('Mobile', 1)], $dashboard->devices);
        self::assertEquals([new Ranked('2xx', 8), new Ranked('4xx', 2)], $dashboard->statuses);
        self::assertEquals([
            new AuthEventRow(self::utc('2026-12-01 08:40:00'), AuthEventType::Login, 'web', null),
            new AuthEventRow(self::utc('2026-12-01 08:31:00'), AuthEventType::LoginFailure, 'web', null),
            new AuthEventRow(self::utc('2026-12-01 08:30:00'), AuthEventType::LoginFailure, 'web', null),
            new AuthEventRow(self::utc('2026-12-01 08:00:00'), AuthEventType::Logout, 'web', 'bob'),
            new AuthEventRow(self::utc('2026-12-01 07:00:00'), AuthEventType::Login, 'web', 'bob'),
            new AuthEventRow(self::utc('2026-11-29 08:00:00'), AuthEventType::Login, 'web', 'alice'),
        ], $dashboard->recentEvents, 'The latest first; a deleted account has no name');
        self::assertEquals([new Counter('Recipes', 12, 'public and private'), new Counter('Ingredients', 40)], $dashboard->counters);
        self::assertSame(10, $dashboard->traffic->total());
    }

    public function testShowsTodayForADayOrLess(): void
    {
        $dashboard = self::dashboard()->build(0);

        self::assertSame(1, $dashboard->days);
        self::assertEquals(self::utc('2026-12-01 00:00:00'), $dashboard->since);
        self::assertSame(['human' => [0], 'bot' => [0], 'ai' => [0]], $dashboard->traffic->values);
        self::assertSame(0, $dashboard->share->total);
        self::assertEquals([new SharePart(TrafficClass::Human, 0, 0.0), new SharePart(TrafficClass::Bot, 0, 0.0), new SharePart(TrafficClass::Ai, 0, 0.0)], $dashboard->share->parts);
        self::assertSame([], $dashboard->recentEvents);
    }

    public function testCountsNoNewAccountsWhenTheUsersHaveNoCreationDate(): void
    {
        self::user('alice', '2026-12-01 09:00:00');
        $doctrine = self::getContainer()->get('doctrine');
        self::assertInstanceOf(ManagerRegistry::class, $doctrine);
        $repository = new AnalyticsRepository(self::connection(), new UserTable($doctrine, TestUser::class, 'username', null));

        self::assertSame([], $repository->dailyNewAccounts(self::utc('2026-11-01 00:00:00')));
        self::assertSame(1, $repository->countAccounts());
    }

    public function testSaysWhenTheUserClassIsNoEntity(): void
    {
        $doctrine = self::getContainer()->get('doctrine');
        self::assertInstanceOf(ManagerRegistry::class, $doctrine);

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('"stdClass" is no Doctrine ORM entity: set issl_analytics.user_class to the app\'s user entity.');

        (new UserTable($doctrine, \stdClass::class, 'username', 'createdAt'))->table();
    }

    public function testListsTenOfEachAtMost(): void
    {
        foreach (range(1, 12) as $number) {
            self::visit('2026-12-01 10:00:00', 'human', 'Chrome', page: true, hash: 'h'.$number, path: \sprintf('/page/%02d', $number));
        }

        self::assertCount(AnalyticsRepository::TOP, self::dashboard()->build(7)->topPages);
    }

    private static function dashboard(): AnalyticsDashboard
    {
        $dashboard = self::getContainer()->get('test.analytics_dashboard');
        self::assertInstanceOf(AnalyticsDashboard::class, $dashboard);

        return $dashboard;
    }

    private static function visit(string $at, string $class, string $agent, ?string $os = null, ?string $device = null, bool $page = false, string $hash = 'h', string $path = '/', int $status = 200, ?string $referrer = null, ?TestUser $user = null): void
    {
        self::connection()->insert('analytics_visit', [
            'occurred_at' => $at, 'path' => $path, 'route' => null, 'method' => 'GET', 'status_code' => $status,
            'traffic_class' => $class, 'agent_name' => $agent, 'os' => $os, 'device' => $device, 'is_page_view' => $page,
            'visitor_hash' => $hash, 'referrer_host' => $referrer, 'user_id' => $user?->getId(),
        ], ['is_page_view' => 'boolean']);
    }

    private static function authEvent(string $at, string $type, string $hash, ?TestUser $user = null): void
    {
        self::connection()->insert('analytics_auth_event', ['occurred_at' => $at, 'type' => $type, 'channel' => 'web', 'visitor_hash' => $hash, 'user_id' => $user?->getId()]);
    }

    private static function utc(string $time): \DateTimeImmutable
    {
        return new \DateTimeImmutable($time, new \DateTimeZone('UTC'));
    }
}
