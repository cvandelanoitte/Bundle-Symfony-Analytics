<?php

declare(strict_types=1);

namespace Issl\AnalyticsBundle\Recording;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Types\Types;
use Issl\AnalyticsBundle\Traffic\TrafficClassifier;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * Writes the rows, through DBAL. Analytics never breaks the app: anything
 * going wrong here (the database down, the tables not migrated yet, headers
 * that make no sense) is logged and the row dropped.
 */
final readonly class AnalyticsRecorder
{
    public function __construct(
        private Connection $connection,
        private TrafficClassifier $classifier,
        private UserIds $users,
        private ClockInterface $clock,
        private ?LoggerInterface $logger,
        #[\SensitiveParameter]
        private string $secret,
    ) {
    }

    public function recordVisit(Request $request, Response $response, ?UserInterface $user): void
    {
        try {
            $path = $request->getPathInfo();
            $traffic = $this->classifier->classify($request->headers->get('User-Agent'), $request->headers->get('Accept-Language'), $path);
            $this->connection->insert('analytics_visit', [
                'occurred_at' => $this->now(),
                'path' => $this->clean($path, 255),
                'route' => $this->clean($this->route($request), 100),
                'method' => $this->clean($request->getMethod(), 10),
                'status_code' => $response->getStatusCode(),
                'traffic_class' => $traffic->class->value,
                'agent_name' => $this->clean($traffic->agent, 60),
                'os' => $traffic->os,
                'device' => $traffic->device,
                'is_page_view' => $this->isPageView($request, $response),
                'visitor_hash' => $this->visitorHash($request),
                'referrer_host' => $this->clean($this->externalReferrerHost($request), 255),
                'user_id' => $this->users->idOf($user),
            ], ['is_page_view' => Types::BOOLEAN]);
        } catch (\Throwable $exception) {
            $this->logger?->warning('Analytics visit not recorded: '.$exception->getMessage());
        }
    }

    public function recordAuthEvent(AuthEventType $type, Request $request, ?UserInterface $user): void
    {
        try {
            $this->connection->insert('analytics_auth_event', [
                'occurred_at' => $this->now(),
                'type' => $type->value,
                'channel' => 'web',
                'visitor_hash' => $this->visitorHash($request),
                'user_id' => $this->users->idOf($user),
            ]);
        } catch (\Throwable $exception) {
            $this->logger?->warning('Analytics sign-in or sign-out not recorded: '.$exception->getMessage());
        }
    }

    private function now(): string
    {
        return $this->clock->now()->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }

    /**
     * Counts the visitors without keeping their IP: keyed on the app's
     * secret and the day, the hash cannot be turned back into an IP, nor
     * followed from one day to the next.
     */
    private function visitorHash(Request $request): string
    {
        $source = $this->clock->now()->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d').'|'.$request->getClientIp().'|'.$request->headers->get('User-Agent');

        return substr(hash_hmac('sha256', $source, $this->secret), 0, 32);
    }

    private function isPageView(Request $request, Response $response): bool
    {
        return $request->isMethod('GET')
            && $response->isSuccessful()
            && str_starts_with((string) $response->headers->get('Content-Type'), 'text/html')
            && !$request->isXmlHttpRequest()
            && !$request->headers->has('Turbo-Frame');
    }

    private function externalReferrerHost(Request $request): ?string
    {
        $host = parse_url((string) $request->headers->get('Referer'), \PHP_URL_HOST);
        if (!\is_string($host) || '' === $host || $host === $request->getHost()) {
            return null;
        }

        return str_starts_with($host, 'www.') ? substr($host, 4) : $host;
    }

    private function route(Request $request): ?string
    {
        $route = $request->attributes->get('_route');

        return \is_string($route) ? $route : null;
    }

    /**
     * What a request carries is anybody's: PostgreSQL refuses invalid UTF-8
     * and NUL bytes.
     */
    private function clean(?string $value, int $maxLength): ?string
    {
        if (null === $value) {
            return null;
        }

        return mb_substr(mb_scrub(str_replace("\0", '', $value), 'UTF-8'), 0, $maxLength, 'UTF-8');
    }
}
