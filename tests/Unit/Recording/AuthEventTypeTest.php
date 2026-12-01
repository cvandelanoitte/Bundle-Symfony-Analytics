<?php

declare(strict_types=1);

namespace Issl\AnalyticsBundle\Tests\Unit\Recording;

use Issl\AnalyticsBundle\Recording\AuthEventType;
use PHPUnit\Framework\TestCase;

final class AuthEventTypeTest extends TestCase
{
    public function testNamesEachKind(): void
    {
        self::assertSame(
            ['login' => 'Sign-in', 'login_failure' => 'Failed sign-in', 'logout' => 'Sign-out'],
            array_combine(array_column(AuthEventType::cases(), 'value'), array_map(static fn (AuthEventType $type): string => $type->label(), AuthEventType::cases())),
        );
    }
}
