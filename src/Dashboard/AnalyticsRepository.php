<?php

declare(strict_types=1);

namespace Issl\AnalyticsBundle\Dashboard;

use Doctrine\DBAL\Connection;
use Issl\AnalyticsBundle\Dashboard\Model\Agent;
use Issl\AnalyticsBundle\Dashboard\Model\AuthEventRow;
use Issl\AnalyticsBundle\Dashboard\Model\Ranked;
use Issl\AnalyticsBundle\Recording\AuthEventType;
use Issl\AnalyticsBundle\Traffic\TrafficClass;

/**
 * Sums over the two tables, in PostgreSQL's SQL (FILTER, days by ::date):
 * DQL has neither. The times are UTC.
 */
final readonly class AnalyticsRepository
{
    public const int TOP = 10;

    private const string HUMAN_PAGE_VIEWS = "traffic_class = 'human' AND is_page_view";

    public function __construct(
        private Connection $connection,
        private UserTable $users,
    ) {
    }

    /**
     * @return array<string, array<string, mixed>> Rows by day (Y-m-d): human, bot, ai, page_views, visitors
     */
    public function dailyTraffic(\DateTimeImmutable $since): array
    {
        return $this->byDay(
            "SELECT occurred_at::date AS day,
                    COUNT(*) FILTER (WHERE traffic_class = 'human') AS human,
                    COUNT(*) FILTER (WHERE traffic_class = 'bot') AS bot,
                    COUNT(*) FILTER (WHERE traffic_class = 'ai') AS ai,
                    COUNT(*) FILTER (WHERE ".self::HUMAN_PAGE_VIEWS.") AS page_views,
                    COUNT(DISTINCT visitor_hash) FILTER (WHERE traffic_class = 'human') AS visitors
             FROM analytics_visit
             WHERE occurred_at >= :since
             GROUP BY day",
            $since,
        );
    }

    /**
     * @return array<string, array<string, mixed>> Rows by day (Y-m-d): login, logout, login_failure
     */
    public function dailyAuthEvents(\DateTimeImmutable $since): array
    {
        return $this->byDay(
            "SELECT occurred_at::date AS day,
                    COUNT(*) FILTER (WHERE type = 'login') AS login,
                    COUNT(*) FILTER (WHERE type = 'logout') AS logout,
                    COUNT(*) FILTER (WHERE type = 'login_failure') AS login_failure
             FROM analytics_auth_event
             WHERE occurred_at >= :since
             GROUP BY day",
            $since,
        );
    }

    /**
     * @return array<string, array<string, mixed>> Rows by day (Y-m-d): accounts; none when the users have no creation date
     */
    public function dailyNewAccounts(\DateTimeImmutable $since): array
    {
        $created = $this->users->created();
        if (null === $created) {
            return [];
        }

        return $this->byDay(
            "SELECT {$created}::date AS day, COUNT(*) AS accounts
             FROM {$this->users->table()}
             WHERE {$created} >= :since
             GROUP BY day",
            $since,
        );
    }

    public function countAccounts(): int
    {
        return $this->number($this->connection->fetchOne("SELECT COUNT(*) FROM {$this->users->table()}"));
    }

    public function countActiveAccounts(\DateTimeImmutable $since): int
    {
        return $this->number($this->connection->fetchOne(
            'SELECT COUNT(DISTINCT user_id) FROM analytics_visit WHERE occurred_at >= :since',
            ['since' => $this->format($since)],
        ));
    }

    /**
     * The failed sign-ins, by daily visitor: roughly how many sources tried.
     */
    public function countFailedLoginSources(\DateTimeImmutable $since): int
    {
        return $this->number($this->connection->fetchOne(
            'SELECT COUNT(DISTINCT visitor_hash) FROM analytics_auth_event WHERE type = :type AND occurred_at >= :since',
            ['type' => AuthEventType::LoginFailure->value, 'since' => $this->format($since)],
        ));
    }

    /**
     * @return list<Ranked>
     */
    public function topPages(\DateTimeImmutable $since): array
    {
        return $this->ranked('path', self::HUMAN_PAGE_VIEWS, $since);
    }

    /**
     * @return list<Ranked>
     */
    public function topNotFound(\DateTimeImmutable $since): array
    {
        return $this->ranked('path', 'status_code = 404', $since);
    }

    /**
     * @return list<Ranked>
     */
    public function topReferrers(\DateTimeImmutable $since): array
    {
        return $this->ranked('referrer_host', "traffic_class = 'human' AND referrer_host IS NOT NULL", $since);
    }

    /**
     * @return list<Ranked>
     */
    public function topBrowsers(\DateTimeImmutable $since): array
    {
        return $this->ranked('agent_name', self::HUMAN_PAGE_VIEWS, $since);
    }

    /**
     * @return list<Ranked>
     */
    public function topSystems(\DateTimeImmutable $since): array
    {
        return $this->ranked('os', self::HUMAN_PAGE_VIEWS, $since);
    }

    /**
     * @return list<Ranked>
     */
    public function topDevices(\DateTimeImmutable $since): array
    {
        return $this->ranked('device', self::HUMAN_PAGE_VIEWS, $since);
    }

    /**
     * @return list<Ranked> "2xx", "3xx"…
     */
    public function statusClasses(\DateTimeImmutable $since): array
    {
        return $this->ranked("(status_code / 100)::text || 'xx'", 'TRUE', $since);
    }

    /**
     * @return list<Agent>
     */
    public function topAgents(TrafficClass $class, \DateTimeImmutable $since): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT agent_name AS name, COUNT(*) AS count, MAX(occurred_at) AS last_seen
             FROM analytics_visit
             WHERE traffic_class = :class AND occurred_at >= :since
             GROUP BY agent_name
             ORDER BY count DESC, name
             LIMIT '.self::TOP,
            ['class' => $class->value, 'since' => $this->format($since)],
        );

        return array_map(fn (array $row): Agent => new Agent($this->text($row['name']), $this->number($row['count']), $this->time($row['last_seen'])), $rows);
    }

    /**
     * @return list<AuthEventRow> The latest first
     */
    public function recentAuthEvents(\DateTimeImmutable $since, int $limit = 15): array
    {
        $rows = $this->connection->fetchAllAssociative(
            "SELECT e.occurred_at, e.type, e.channel, u.{$this->users->name()} AS username
             FROM analytics_auth_event e
             LEFT JOIN {$this->users->table()} u ON u.{$this->users->id()} = e.user_id
             WHERE e.occurred_at >= :since
             ORDER BY e.occurred_at DESC, e.id DESC
             LIMIT ".max(1, $limit),
            ['since' => $this->format($since)],
        );

        return array_map(fn (array $row): AuthEventRow => new AuthEventRow(
            $this->time($row['occurred_at']),
            AuthEventType::tryFrom($this->text($row['type'])),
            $this->text($row['channel']),
            null === $row['username'] ? null : $this->text($row['username']),
        ), $rows);
    }

    /**
     * @return int The rows deleted
     */
    public function purgeOlderThan(\DateTimeImmutable $before): int
    {
        $deleted = 0;
        foreach (['analytics_visit', 'analytics_auth_event'] as $table) {
            $deleted += (int) $this->connection->executeStatement("DELETE FROM {$table} WHERE occurred_at < :before", ['before' => $this->format($before)]);
        }

        return $deleted;
    }

    /**
     * @return list<Ranked>
     */
    private function ranked(string $column, string $filter, \DateTimeImmutable $since): array
    {
        $rows = $this->connection->fetchAllAssociative(
            "SELECT {$column} AS name, COUNT(*) AS count
             FROM analytics_visit
             WHERE {$filter} AND occurred_at >= :since
             GROUP BY name
             ORDER BY count DESC, name
             LIMIT ".self::TOP,
            ['since' => $this->format($since)],
        );

        return array_map(fn (array $row): Ranked => new Ranked($this->text($row['name']), $this->number($row['count'])), $rows);
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function byDay(string $sql, \DateTimeImmutable $since): array
    {
        $rows = [];
        foreach ($this->connection->fetchAllAssociative($sql, ['since' => $this->format($since)]) as $row) {
            $rows[$this->text($row['day'])] = $row;
        }

        return $rows;
    }

    private function format(\DateTimeImmutable $date): string
    {
        return $date->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }

    private function time(mixed $value): \DateTimeImmutable
    {
        return new \DateTimeImmutable($this->text($value), new \DateTimeZone('UTC'));
    }

    private function number(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : 0;
    }

    private function text(mixed $value): string
    {
        return \is_scalar($value) ? (string) $value : '';
    }
}
