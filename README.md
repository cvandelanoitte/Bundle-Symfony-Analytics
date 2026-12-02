issl/analytics-bundle
=====================

Admin analytics for the ISSL Symfony apps:

- **each request recorded** once its response is sent, and sorted into humans,
  bots and AI agents from what it declares (User-Agent, Accept-Language, the path):
  the AI crawlers and assistants by name, the other bots, the browsers, systems and
  devices of the humans;
- **the sign-ins and sign-outs**, not the hourly silent re-check of a session by
  `issl/sso-bundle`, nor a stateless firewall's sign-in of each API request;
- **no IP stored**: the visitors are counted by a hash of the day, the IP and the
  User-Agent, keyed on the app's secret;
- **the figures of an admin page** for a period: headline figures, series per day,
  the share of humans, bots and AI, the agents, the top pages, the 404s, the
  referrers, the browsers, systems, devices and statuses, the recent sign-ins, and
  the app's own figures. **The app draws the page**, in its own design;
- **a purge** of the rows older than a year.

Symfony 7.4 and 8.x, PHP 8.4+, Doctrine ORM 3 and DBAL 4, PostgreSQL. PHP-FPM or
RoadRunner: the services keep no state between requests.

# Install

```bash
composer config repositories.analytics-bundle vcs https://github.com/cvandelanoitte/Bundle-Symfony-Analytics.git
composer require issl/analytics-bundle:^0.1
```

Flex registers the bundle. Then:

```yaml
# config/packages/issl_analytics.yaml
issl_analytics:
    user_class: App\Entity\User           # the user entity: the rows point to it
    dashboard_route: app_admin_analytics  # the app's page: its views are not counted
    # user_name_field: username           # shown in the recent sign-ins
    # user_created_field: createdAt       # for the new accounts; null leaves them out
    # ignored_paths: ['/_profiler', '/_wdt', '/_error', '/assets/']
    # retention_days: 365                 # issl:analytics:purge's default
```

The bundle maps two tables, `analytics_visit` and `analytics_auth_event`, with a
foreign key to the users (`ON DELETE SET NULL`): `bin/console make:migration`
writes their migration. Their ids are `IDENTITY` columns, whatever the app's
preference: the rows are inserted through DBAL, without one.

Behind a reverse proxy, the client IP needs the proxy trusted (`trusted_proxies`,
and `trusted_headers` with `x-forwarded-for`, `x-forwarded-proto` and
`x-forwarded-port`, or the scheme of the redirects breaks); else every visitor of
a day is one.

# The page

The app's controller asks the dashboard for a period, and draws it:

```php
#[Route('/admin/analytics', name: 'app_admin_analytics', methods: ['GET'])]
public function analytics(AnalyticsDashboard $dashboard, #[MapQueryParameter] int $period = 30): Response
{
    return $this->render('admin/analytics.html.twig', [
        'dashboard' => $dashboard->build(\in_array($period, [7, 30, 90], true) ? $period : 30),
    ]);
}
```

`Dashboard` (`Issl\AnalyticsBundle\Dashboard\Model`), for a period ending today:

| Field | What |
|---|---|
| `days`, `since` | the period's length, its first day (midnight UTC) |
| `kpis` | `accounts`, `newAccounts`, `activeAccounts`, `pageViews`, `dailyVisitors`, `humanRequests`, `botRequests`, `aiRequests`, `logins`, `logouts`, `failedLogins`, `failedLoginSources` |
| `counters` | the app's own figures (`Counter`: `label`, `value`, `hint`) |
| `share` | `total`, and `parts` for humans, bots and AI: `class`, `count`, `percent` |
| `traffic`, `audience`, `signIns`, `accounts` | `DailySeries`: `days`, and per key a figure a day (`of(key)`, `total(key)`); keys `human`/`bot`/`ai`, `page_views`/`visitors`, `login`/`logout`/`login_failure`, `accounts` |
| `aiAgents`, `bots` | `Agent`: `name`, `count`, `lastSeen` (UTC), the most active first, 10 at most |
| `topPages`, `notFound`, `referrers`, `browsers`, `systems`, `devices`, `statuses` | `Ranked`: `name`, `count`, 10 at most |
| `recentEvents` | `AuthEventRow`: `occurredAt` (UTC), `type` (`AuthEventType`, `label()`), `channel`, `username` (null once the account is gone), the latest first |

A minimal template:

```twig
<h1>Analytics, {{ dashboard.days }} days</h1>
<p>{{ dashboard.kpis.pageViews }} page views, {{ dashboard.kpis.dailyVisitors }} visitors a day</p>
<ul>
    {% for part in dashboard.share.parts %}<li>{{ part.class.value }}: {{ part.count }} ({{ part.percent }} %)</li>{% endfor %}
</ul>
<table>
    {% for agent in dashboard.aiAgents %}<tr><td>{{ agent.name }}</td><td>{{ agent.count }}</td><td>{{ agent.lastSeen|date('j M H:i') }}</td></tr>{% endfor %}
</table>
```

The app's own figures come from a service implementing
`CounterProviderInterface` (autoconfigured):

```php
final readonly class AnalyticsCounters implements CounterProviderInterface
{
    public function __construct(private RecipeRepository $recipes) {}

    public function counters(): iterable
    {
        yield new Counter('Recipes', $this->recipes->count(), 'public and private');
    }
}
```

# The purge

`issl:analytics:purge [--days=365]` deletes the older rows: the bots alone would
grow the tables for ever. With the Scheduler, once a month:

```php
RecurringMessage::cron('0 4 1 * *', new RunCommandMessage('issl:analytics:purge'))
```

Else from a cron.

# Rules to keep

Each one has its test.

- **Analytics never breaks the app.** The rows go through DBAL, never through the
  EntityManager of the request; the visits in `kernel.terminate`, once the response
  is sent (PHP-FPM and RoadRunner alike); a failure is logged as a warning and the
  row dropped (between a deployment and its migration, say).
- **A sign-in is a person's.** Not the hourly silent re-check of an open session by
  `issl/sso-bundle` (`AnalyticsSubscriber::SSO_SILENT_CHECK`, its
  `OidcAuthenticator::SILENT_CHECK_ATTRIBUTE`), nor a stateless firewall's (an API
  token signs in each request). A `/logout` without a session is no sign-out.
- **No IP, no query string, no name typed** is stored. A visitor is a hash of the
  day, the IP and the User-Agent, keyed on `kernel.secret`: it cannot be turned
  back, nor followed from one day to the next.
- **The admin reading the page is not counted**: its successful views
  (`dashboard_route`). A refused try is traffic, and is.
- **No session is opened after the response.** The visitor is read in
  `kernel.response`, before the session is saved and closed, and only from a
  request that opened it, or from a stateless firewall; a request that never
  opened it is anonymous. Loading a lazy firewall's token later would open the
  session again, and nothing would close it: under RoadRunner its lock (PHP's
  session files lock) would stay with the worker, and hold up the visitor's next
  request until that worker serves another.
- **What a request carries is cleaned**: PostgreSQL refuses invalid UTF-8 and NUL
  bytes; the lengths are cut to the columns'.

# Reading the figures

- **The human share is a maximum**: a bot that fully imitates a browser is human.
- **Humans include the anonymous visitors** of the public pages, so the visitors
  can outnumber the accounts.
- **Visitors a day is an average**, not a total: a visitor is not followed from
  day to day.
- **The days are UTC.**
- **Not counted**: what never reaches PHP (the static files a web server or
  RoadRunner serves), and the ignored paths.
- **Failed sign-ins** only exist in an app that had a login form of its own: with
  the single sign-on, they happen at the identity provider.

# Moving an app with its own copy

cooking, finance and media had their own analytics before the bundle, with the
same two tables: their rows stay. For each: remove its `AnalyticsVisit`,
`AnalyticsAuthEvent`, `TrafficClass`, `AuthEventType`, `TrafficClassifier`,
`AnalyticsRecorder`, `AnalyticsSubscriber`, `AnalyticsRepository`,
`AnalyticsDashboard` and `PurgeAnalyticsCommand`; install the bundle; give its
page the `Dashboard` (the arrays of its old dashboard become these objects), its
figures a `CounterProviderInterface`, and its cron `issl:analytics:purge`. The
migration `make:migration` writes then holds at most a renamed index or default.

# Design

| Class | Role |
|---|---|
| `Traffic\TrafficClassifier` | human, bot or AI, the agent's name, the human's system and device |
| `EventSubscriber\AnalyticsSubscriber` | `kernel.terminate`, `LoginSuccessEvent`, `LogoutEvent` |
| `Recording\AnalyticsRecorder` | the rows, through DBAL; the visitor hash |
| `Recording\UserIds` | a user's id, from the mapping of `user_class` |
| `Entity\AnalyticsVisit`, `Entity\AnalyticsAuthEvent` | the tables, for the schema alone |
| `Dashboard\AnalyticsRepository` | the sums, in PostgreSQL's SQL |
| `Dashboard\UserTable` | the user table and columns, quoted as Doctrine does |
| `Dashboard\AnalyticsDashboard` | the `Dashboard` of a period |
| `Command\PurgeAnalyticsCommand` | `issl:analytics:purge` |

# Development

The tests and the QA tools run in Docker: PHP 8.5 with `pdo_pgsql` and pcov
(`docker/test/Dockerfile`), and a PostgreSQL 17 started for the tests, on a network
of its own.

```bash
make qa     # the dependencies, PHPUnit with its coverage, PHPStan (max), the coding standard
make down   # remove the database and its network
```

The functional tests run a small app (`tests/Support/TestKernel.php`): a session
firewall and a stateless one, a user entity in the table `user` under Doctrine's
default naming strategy, an analytics page. Tested with Symfony 8.2 and 7.4,
Doctrine ORM 3.8 and 3.7, DBAL 4.6 and 4.5.
