<?php

declare(strict_types=1);

namespace Issl\AnalyticsBundle\EventSubscriber;

use Issl\AnalyticsBundle\Recording\AnalyticsRecorder;
use Issl\AnalyticsBundle\Recording\AuthEventType;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\Event\TerminateEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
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

    /** The request attribute holding the visitor, from the response to the end. */
    public const string VISITOR = '_issl_analytics_visitor';

    /**
     * @param TokenStorageInterface $tokens         The firewall's token, without the session's usage tracking (security.untracked_token_storage)
     * @param ?string               $dashboardRoute The analytics page's route: its successful views are not counted
     * @param list<string>          $ignoredPaths   Path prefixes never recorded
     */
    public function __construct(
        private AnalyticsRecorder $recorder,
        private Security $security,
        private TokenStorageInterface $tokens,
        private ?string $dashboardRoute,
        private array $ignoredPaths,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            // Before the session listener saves and closes the session (-1000).
            KernelEvents::RESPONSE => ['onResponse', -900],
            KernelEvents::TERMINATE => 'onTerminate',
            LoginSuccessEvent::class => 'onLoginSuccess',
            LogoutEvent::class => 'onLogout',
        ];
    }

    /**
     * The visitor, while the session is still open: the user of a request
     * that opened it, or of a stateless firewall, which has none. A request
     * that never opened it is anonymous: reading a lazy firewall's token
     * would open it, and once the response is sent nothing would close it;
     * under RoadRunner its lock (PHP's session files lock) would stay with
     * the worker, and hold up the visitor's next request.
     */
    public function onResponse(ResponseEvent $event): void
    {
        $request = $event->getRequest();
        if ($event->isMainRequest() && ($this->sessionIsOpen($request) || true === $this->security->getFirewallConfig($request)?->isStateless())) {
            $request->attributes->set(self::VISITOR, $this->tokens->getToken()?->getUser());
        }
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

        $visitor = $request->attributes->get(self::VISITOR);
        $this->recorder->recordVisit($request, $response, $visitor instanceof UserInterface ? $visitor : null);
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

    private function sessionIsOpen(Request $request): bool
    {
        return $request->hasSession(true) && $request->getSession()->isStarted();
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
