<?php

declare(strict_types=1);

namespace Issl\AnalyticsBundle\Recording;

/**
 * A sign-in or a sign-out. A failed sign-in happens at the identity provider
 * and never reaches the app: login_failure only names the rows of the apps
 * that had a login form of their own.
 */
enum AuthEventType: string
{
    case Login = 'login';
    case LoginFailure = 'login_failure';
    case Logout = 'logout';

    public function label(): string
    {
        return match ($this) {
            self::Login => 'Sign-in',
            self::LoginFailure => 'Failed sign-in',
            self::Logout => 'Sign-out',
        };
    }
}
