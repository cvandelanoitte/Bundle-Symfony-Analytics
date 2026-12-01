<?php

declare(strict_types=1);

namespace Issl\AnalyticsBundle\Tests\Support;

use Issl\AnalyticsBundle\EventSubscriber\AnalyticsSubscriber;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Http\Authenticator\AbstractAuthenticator;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Passport;
use Symfony\Component\Security\Http\Authenticator\Passport\SelfValidatingPassport;

/**
 * Signs in whoever ?sign-in= names, as the single sign-on would; with
 * &silent, as its silent re-check of a session does.
 */
final class TestAuthenticator extends AbstractAuthenticator
{
    public function supports(Request $request): bool
    {
        return $request->query->has('sign-in');
    }

    public function authenticate(Request $request): Passport
    {
        if ($request->query->has('silent')) {
            $request->attributes->set(AnalyticsSubscriber::SSO_SILENT_CHECK, true);
        }

        return new SelfValidatingPassport(new UserBadge($request->query->getString('sign-in')));
    }

    public function onAuthenticationSuccess(Request $request, TokenInterface $token, string $firewallName): ?Response
    {
        return null;
    }

    public function onAuthenticationFailure(Request $request, AuthenticationException $exception): Response
    {
        return new Response('Refused', Response::HTTP_UNAUTHORIZED);
    }
}
