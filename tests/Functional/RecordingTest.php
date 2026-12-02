<?php

declare(strict_types=1);

namespace Issl\AnalyticsBundle\Tests\Functional;

use Issl\AnalyticsBundle\EventSubscriber\AnalyticsSubscriber;
use Issl\AnalyticsBundle\Recording\UserIds;
use Issl\AnalyticsBundle\Tests\Support\Database;
use Issl\AnalyticsBundle\Tests\Support\Entity\TestUser;
use Issl\AnalyticsBundle\Tests\Support\TestKernel;
use Issl\AnalyticsBundle\Tests\Support\TestLogger;
use Issl\SsoBundle\Security\OidcAuthenticator;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Security\Core\User\InMemoryUser;

/**
 * What a request leaves in the tables: its visit, a sign-in or a sign-out,
 * and nothing that breaks the app.
 */
final class RecordingTest extends WebTestCase
{
    use ClockSensitiveTrait;
    use Database;

    private const string CHROME = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/142.0.0.0 Safari/537.36';
    private const array BROWSER = ['HTTP_USER_AGENT' => self::CHROME, 'HTTP_ACCEPT_LANGUAGE' => 'fr-FR,fr;q=0.9,en;q=0.8'];

    private KernelBrowser $browser;

    protected static function getKernelClass(): string
    {
        return TestKernel::class;
    }

    protected function setUp(): void
    {
        self::mockTime('2026-12-01 12:00:00');
        $this->browser = self::createClient();
        $this->browser->disableReboot();
        self::resetDatabase();
    }

    public function testRecordsAHumansPageViewOnceTheResponseIsSent(): void
    {
        $this->browser->request('GET', '/', server: self::BROWSER + ['HTTP_REFERER' => 'https://www.example.org/a/page?q=1']);

        self::assertResponseIsSuccessful();
        $visit = self::rows('analytics_visit')[0];
        self::assertSame(
            ['2026-12-01 12:00:00', '/', 'page', 'GET', 200, 'human', 'Chrome', 'Windows', 'Desktop', true, 'example.org', null],
            [$visit['occurred_at'], $visit['path'], $visit['route'], $visit['method'], $visit['status_code'], $visit['traffic_class'], $visit['agent_name'], $visit['os'], $visit['device'], $visit['is_page_view'], $visit['referrer_host'], $visit['user_id']],
        );
        self::assertMatchesRegularExpression('/^[0-9a-f]{32}$/', self::text($visit['visitor_hash']));
    }

    public function testCountsOnlyTheBrowsersNavigationsAsPageViewsAndOtherSitesAsReferrers(): void
    {
        $this->browser->request('GET', '/', server: self::BROWSER + ['HTTP_REFERER' => 'http://localhost/elsewhere']);
        $this->browser->request('GET', '/', server: self::BROWSER + ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']);
        $this->browser->request('GET', '/', server: self::BROWSER + ['HTTP_TURBO_FRAME' => 'list']);
        $this->browser->request('GET', '/api/ping', server: self::BROWSER);
        $this->browser->request('POST', '/', server: self::BROWSER);
        $this->browser->request('GET', '/missing', server: self::BROWSER);

        $visits = self::rows('analytics_visit');
        self::assertSame([true, false, false, false, false, false], array_column($visits, 'is_page_view'));
        self::assertSame([null, null, null, null, null, null], array_column($visits, 'referrer_host'), 'Not the app itself');
        self::assertSame([200, 200, 200, 200, 200, 404], array_column($visits, 'status_code'));
        self::assertNull($visits[5]['route']);
    }

    public function testKeepsTheVisitorsOfADayApartWithoutTheirAddress(): void
    {
        $this->browser->request('GET', '/', server: self::BROWSER + ['REMOTE_ADDR' => '203.0.113.7']);
        $this->browser->request('GET', '/', server: self::BROWSER + ['REMOTE_ADDR' => '203.0.113.7']);
        $this->browser->request('GET', '/', server: self::BROWSER + ['REMOTE_ADDR' => '203.0.113.8']);
        $this->browser->request('GET', '/', server: ['HTTP_USER_AGENT' => self::CHROME.' Edg/142.0', 'HTTP_ACCEPT_LANGUAGE' => 'fr', 'REMOTE_ADDR' => '203.0.113.7']);
        self::mockTime('2026-12-02 08:00:00');
        $this->browser->request('GET', '/', server: self::BROWSER + ['REMOTE_ADDR' => '203.0.113.7']);

        $hashes = array_column(self::rows('analytics_visit'), 'visitor_hash');
        self::assertSame($hashes[0], $hashes[1], 'The same visitor, the same day');
        self::assertCount(4, array_unique(array_map(self::text(...), \array_slice($hashes, 1))), 'Another address, another browser, another day: another visitor');
        self::assertStringNotContainsString('203.0.113', implode(' ', array_map(self::text(...), array_merge(...array_map(array_values(...), self::rows('analytics_visit'))))));
    }

    public function testSortsTheBotsAndTheAiAgents(): void
    {
        $this->browser->request('GET', '/', server: ['HTTP_USER_AGENT' => 'Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko; compatible; GPTBot/1.2; +https://openai.com/gptbot)']);
        $this->browser->request('GET', '/', server: ['HTTP_USER_AGENT' => 'curl/8.5.0']);
        $this->browser->request('GET', '/', server: ['HTTP_USER_AGENT' => '']);
        $this->browser->request('GET', '/', server: ['HTTP_USER_AGENT' => self::CHROME, 'HTTP_ACCEPT_LANGUAGE' => '']);
        $this->browser->request('GET', '/.env', server: self::BROWSER);

        $visits = self::rows('analytics_visit');
        self::assertSame(['ai', 'bot', 'bot', 'bot', 'bot'], array_column($visits, 'traffic_class'));
        self::assertSame(['GPTBot', 'curl', 'No user agent', 'Spoofed browser', 'Vulnerability scanner'], array_column($visits, 'agent_name'));
        self::assertSame([null, null, null, null, null], array_column($visits, 'os'), 'A system and a device for the humans alone');
    }

    public function testRecordsTheSignedInUser(): void
    {
        $bob = self::user('bob');

        $this->browser->request('GET', '/?sign-in=bob', server: self::BROWSER);
        $this->browser->request('GET', '/', server: self::BROWSER);

        self::assertSame([$bob->getId(), $bob->getId()], array_column(self::rows('analytics_visit'), 'user_id'));
    }

    public function testNeverOpensTheSessionOnceTheResponseIsSent(): void
    {
        $bob = self::user('bob');

        $this->browser->request('GET', '/?sign-in=bob', server: self::BROWSER);
        $this->browser->request('GET', '/public', server: self::BROWSER);

        self::assertFalse($this->browser->getRequest()->getSession()->isStarted(), 'Reading the user then would open the session, and keep its lock');
        self::assertSame([$bob->getId(), null], array_column(self::rows('analytics_visit'), 'user_id'), 'A page that never read its user is anonymous');
    }

    public function testRecordsTheSignInsAndSignOuts(): void
    {
        $bob = self::user('bob');

        $this->browser->request('GET', '/?sign-in=bob', server: self::BROWSER);
        $this->browser->request('GET', '/?sign-in=bob&silent=1', server: self::BROWSER);
        $this->browser->request('GET', '/api/ping?sign-in=bob', server: self::BROWSER);
        $this->browser->request('GET', '/logout', server: self::BROWSER);
        $this->browser->request('GET', '/logout', server: self::BROWSER);

        self::assertSame([$bob->getId(), $bob->getId(), $bob->getId(), null, null], array_column(self::rows('analytics_visit'), 'user_id'), 'The API\'s too, by its token; no one once signed out');
        $events = self::rows('analytics_auth_event');
        self::assertSame([['login', 'web', $bob->getId()], ['logout', 'web', $bob->getId()]], array_map(static fn (array $event): array => [$event['type'], $event['channel'], $event['user_id']], $events), 'Not the silent re-check, nor the API token, nor a /logout without a session');
        self::assertSame($events[0]['visitor_hash'], self::rows('analytics_visit')[0]['visitor_hash']);
        self::assertSame('2026-12-01 12:00:00', $events[0]['occurred_at']);
    }

    public function testLeavesOutTheIgnoredPathsAndTheAnalyticsPagesOwnViews(): void
    {
        self::user('alice', roles: ['ROLE_USER', 'ROLE_SUPER_ADMIN']);
        self::user('bob');

        $this->browser->request('GET', '/_profiler/abc123', server: self::BROWSER);
        $this->browser->request('GET', '/assets/app-1a2b3c.css', server: self::BROWSER);
        $this->browser->request('GET', '/admin/analytics?sign-in=bob', server: self::BROWSER);
        self::assertResponseStatusCodeSame(403);
        $this->browser->request('GET', '/logout', server: self::BROWSER);
        $this->browser->request('GET', '/admin/analytics?sign-in=alice', server: self::BROWSER);
        self::assertResponseIsSuccessful();

        self::assertSame([['/admin/analytics', 403], ['/logout', 302]], array_map(static fn (array $visit): array => [$visit['path'], $visit['status_code']], self::rows('analytics_visit')), 'A refused try is traffic');
    }

    public function testCleansWhatTheRequestCarries(): void
    {
        $long = '/'.str_repeat('a', 300);

        $this->browser->request('GET', $long, server: self::BROWSER + ['HTTP_REFERER' => "http://ex\0am\xFFple.org/"]);

        $visit = self::rows('analytics_visit')[0];
        self::assertSame(255, mb_strlen(self::text($visit['path'])));
        self::assertSame('ex_am?ple.org', $visit['referrer_host'], 'PHP reads a NUL as "_", the bundle an invalid byte as "?"');
    }

    public function testNeverBreaksTheApp(): void
    {
        self::user('bob');
        self::connection()->executeStatement('DROP TABLE analytics_visit');
        self::connection()->executeStatement('DROP TABLE analytics_auth_event');

        $this->browser->request('GET', '/?sign-in=bob', server: self::BROWSER);
        $this->browser->request('GET', '/logout', server: self::BROWSER);

        self::assertResponseRedirects('/');
        $logger = self::getContainer()->get('logger');
        self::assertInstanceOf(TestLogger::class, $logger);
        $warnings = array_values(array_filter($logger->records, static fn (string $record): bool => str_starts_with($record, 'warning: Analytics')));
        self::assertCount(4, $warnings);
        self::assertStringStartsWith('warning: Analytics sign-in or sign-out not recorded: ', $warnings[0]);
        self::assertStringStartsWith('warning: Analytics visit not recorded: ', $warnings[1]);
    }

    public function testKnowsTheAppsUsersAlone(): void
    {
        $users = self::getContainer()->get('issl_analytics.user_ids');
        self::assertInstanceOf(UserIds::class, $users);

        self::assertNull($users->idOf(null));
        self::assertNull($users->idOf(new InMemoryUser('token', null)));
        self::assertNull($users->idOf(new TestUser('new', new \DateTimeImmutable())), 'Not saved yet');
        self::assertSame(self::user('bob')->getId(), $users->idOf(self::entityManager()->getRepository(TestUser::class)->findOneBy(['username' => 'bob'])));
    }

    public function testReadsTheSingleSignOnsFlag(): void
    {
        // Both are constants to PHPStan; the test is for a later single sign-on bundle.
        self::assertSame(OidcAuthenticator::SILENT_CHECK_ATTRIBUTE, AnalyticsSubscriber::SSO_SILENT_CHECK); // @phpstan-ignore staticMethod.alreadyNarrowedType
    }

    private static function text(mixed $value): string
    {
        return \is_scalar($value) ? (string) $value : '';
    }
}
