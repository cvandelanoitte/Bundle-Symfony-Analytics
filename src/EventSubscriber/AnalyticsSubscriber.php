<?php

declare(strict_types=1);

namespace Issl\AnalyticsBundle\EventSubscriber;

use Issl\AnalyticsBundle\Recording\AnalyticsRecorder;
use Issl\AnalyticsBundle\Recording\AuthEventType;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\TerminateEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Http\Event\LoginSuccessEvent;
use Symfony\Component\Security\Http\Event\LogoutEvent;

/**
 * Records each request once its response is sent, and the sign-ins and
 * sign-outs.
 */
final readonly class AnalyticsSubscriber implements EventSubscriberInterface
{
    /**
     * The request attribute of the single sign-on's hourly silent re-check
     * of a session (issl/sso-bundle, OidcAuthenticator::SILENT_CHECK_ATTRIBUTE):
     * it signs in again, but nobody did.
     */
    public const string SSO_SILENT_CHECK = '_issl_sso_silent';

    /**
     * @param ?string      $dashboardRoute The analytics page's route: its successful views are not counted
     * @param list<string> $ignoredPaths   Path prefixes never recorded
     */
    public function __construct(
        private AnalyticsRecorder $recorder,
        private Security $security,
        private ?string $dashboardRoute,
        private array $ignoredPaths,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            KernelEvents::TERMINATE => 'onTerminate',
            LoginSuccessEvent::class => 'onLoginSuccess',
            LogoutEvent::class => 'onLogout',
        ];
    }

    /**
     * After the response is sent (RoadRunner and PHP-FPM alike), so recording
     * makes nobody wait.
     */
    public function onTerminate(TerminateEvent $event): void
    {
        $request = $event->getRequest();
        $response = $event->getResponse();
        if ($this->isIgnored($request, $response)) {
            return;
        }

        $this->recorder->recordVisit($request, $response, $this->currentUser());
    }

    /**
     * A sign-in through the identity provider. Not the silent re-check of an
     * open session, nor a stateless firewall's, which signs in each request
     * of its token.
     */
    public function onLoginSuccess(LoginSuccessEvent $event): void
    {
        $request = $event->getRequest();
        if (true === $request->attributes->get(self::SSO_SILENT_CHECK) || true === $this->security->getFirewallConfig($request)?->isStateless()) {
            return;
        }

        $this->recorder->recordAuthEvent(AuthEventType::Login, $request, $event->getUser());
    }

    /**
     * A /logout without a session signs nobody out.
     */
    public function onLogout(LogoutEvent $event): void
    {
        $token = $event->getToken();
        if (null === $token) {
            return;
        }

        $this->recorder->recordAuthEvent(AuthEventType::Logout, $event->getRequest(), $token->getUser());
    }

    /**
     * A lazy firewall may not have read the token of a public page yet, and
     * reading it now, the response sent, can fail on the session: the visit
     * is then anonymous, rather than lost.
     */
    private function currentUser(): ?UserInterface
    {
        try {
            return $this->security->getUser();
        } catch (\Throwable) {
            return null;
        }
    }

    private function isIgnored(Request $request, Response $response): bool
    {
        // The admin reading the page must not inflate it; a refused try is traffic.
        if (null !== $this->dashboardRoute && $this->dashboardRoute === $request->attributes->get('_route') && $response->isSuccessful()) {
            return true;
        }

        $path = $request->getPathInfo();

        return [] !== array_filter($this->ignoredPaths, static fn (string $prefix): bool => str_starts_with($path, $prefix));
    }
}
