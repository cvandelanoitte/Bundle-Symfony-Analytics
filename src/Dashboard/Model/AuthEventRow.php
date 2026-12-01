<?php

declare(strict_types=1);

namespace Issl\AnalyticsBundle\Dashboard\Model;

use Issl\AnalyticsBundle\Recording\AuthEventType;

/**
 * A sign-in or sign-out: when (UTC), which, by whom (null once the account
 * is gone), from where ("web").
 */
final readonly class AuthEventRow
{
    public function __construct(
        public \DateTimeImmutable $occurredAt,
        public ?AuthEventType $type,
        public string $channel,
        public ?string $username,
    ) {
    }
}
