<?php

declare(strict_types=1);

namespace Issl\AnalyticsBundle\Tests\Functional;

use Issl\AnalyticsBundle\Tests\Support\Database;
use Issl\AnalyticsBundle\Tests\Support\TestKernel;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * issl:analytics:purge, and the schema the bundle maps.
 */
final class PurgeCommandTest extends KernelTestCase
{
    use ClockSensitiveTrait;
    use Database;

    private CommandTester $command;

    protected static function getKernelClass(): string
    {
        return TestKernel::class;
    }

    protected function setUp(): void
    {
        self::mockTime('2026-12-01 12:00:00');
        $kernel = self::bootKernel();
        self::resetDatabase();
        $this->command = new CommandTester((new Application($kernel))->find('issl:analytics:purge'));
        foreach (['2025-11-30 11:59:59', '2025-12-01 12:00:01', '2026-11-20 08:00:00'] as $at) {
            self::connection()->insert('analytics_visit', ['occurred_at' => $at, 'path' => '/', 'method' => 'GET', 'status_code' => 200, 'traffic_class' => 'human', 'is_page_view' => true, 'visitor_hash' => 'h'], ['is_page_view' => 'boolean']);
            self::connection()->insert('analytics_auth_event', ['occurred_at' => $at, 'type' => 'login', 'channel' => 'web', 'visitor_hash' => 'h']);
        }
    }

    public function testKeepsAYearByDefault(): void
    {
        self::assertSame(Command::SUCCESS, $this->command->execute([]));

        self::assertStringContainsString('2 analytics row(s) older than 365 days deleted.', $this->command->getDisplay());
        self::assertSame(['2025-12-01 12:00:01', '2026-11-20 08:00:00'], array_column(self::rows('analytics_visit'), 'occurred_at'));
        self::assertSame(['2025-12-01 12:00:01', '2026-11-20 08:00:00'], array_column(self::rows('analytics_auth_event'), 'occurred_at'));
    }

    public function testKeepsThePeriodAsked(): void
    {
        self::assertSame(Command::SUCCESS, $this->command->execute(['--days' => '30']));

        self::assertStringContainsString('4 analytics row(s) older than 30 days deleted.', $this->command->getDisplay());
        self::assertSame(['2026-11-20 08:00:00'], array_column(self::rows('analytics_visit'), 'occurred_at'));
    }

    public function testRefusesAPeriodThatIsNone(): void
    {
        foreach (['0', '-3', 'a week'] as $days) {
            self::assertSame(Command::FAILURE, $this->command->execute(['--days' => $days]));
            self::assertStringContainsString('--days must be a positive number of days.', $this->command->getDisplay());
        }
        self::assertCount(3, self::rows('analytics_visit'));
    }

    public function testMapsTheTablesTheAppsHadWithTheirLinkToTheUsers(): void
    {
        $columns = self::connection()->fetchFirstColumn("SELECT column_name FROM information_schema.columns WHERE table_name = 'analytics_visit' ORDER BY ordinal_position");
        $identity = self::connection()->fetchAssociative("SELECT is_identity, identity_generation FROM information_schema.columns WHERE table_name = 'analytics_visit' AND column_name = 'id'");
        $keys = self::connection()->fetchAllNumeric(
            "SELECT ccu.table_name, kcu.column_name, rc.delete_rule
             FROM information_schema.referential_constraints rc
             JOIN information_schema.key_column_usage kcu ON kcu.constraint_name = rc.constraint_name
             JOIN information_schema.constraint_column_usage ccu ON ccu.constraint_name = rc.constraint_name
             WHERE kcu.table_name IN ('analytics_visit', 'analytics_auth_event')
             ORDER BY kcu.table_name",
        );

        self::assertSame(['id', 'occurred_at', 'path', 'route', 'method', 'status_code', 'traffic_class', 'agent_name', 'os', 'device', 'is_page_view', 'visitor_hash', 'referrer_host', 'user_id'], $columns);
        self::assertSame(['is_identity' => 'YES', 'identity_generation' => 'BY DEFAULT'], $identity);
        self::assertSame([['user', 'user_id', 'SET NULL'], ['user', 'user_id', 'SET NULL']], $keys);
    }
}
