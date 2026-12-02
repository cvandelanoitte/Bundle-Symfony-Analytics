<?php

declare(strict_types=1);

namespace Issl\AnalyticsBundle\Tests\Support;

use Doctrine\Bundle\DoctrineBundle\DoctrineBundle;
use Issl\AnalyticsBundle\Dashboard\AnalyticsDashboard;
use Issl\AnalyticsBundle\IsslAnalyticsBundle;
use Issl\AnalyticsBundle\Tests\Support\Entity\TestUser;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Bundle\SecurityBundle\SecurityBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/**
 * A minimal app on PostgreSQL (DATABASE_URL): a session firewall and a
 * stateless API one, both signing in through TestAuthenticator, an admin
 * area, and the bundle set to its user entity and its analytics page.
 */
final class TestKernel extends Kernel
{
    use MicroKernelTrait;

    public function registerBundles(): iterable
    {
        yield new FrameworkBundle();
        yield new SecurityBundle();
        yield new DoctrineBundle();
        yield new IsslAnalyticsBundle();
    }

    public function getProjectDir(): string
    {
        // Not the bundle folder: Symfony writes config/reference.php into the project.
        return sys_get_temp_dir().'/issl-analytics-bundle-tests';
    }

    public function getCacheDir(): string
    {
        return sys_get_temp_dir().'/issl-analytics-bundle-tests/'.$this->environment.'/cache';
    }

    public function getLogDir(): string
    {
        return sys_get_temp_dir().'/issl-analytics-bundle-tests/'.$this->environment.'/log';
    }

    /**
     * A page that reads its user, as a layout naming who is signed in does.
     */
    public function page(#[CurrentUser] ?UserInterface $user): Response
    {
        return new Response('<!doctype html><title>'.($user?->getUserIdentifier() ?? 'Page').'</title>', Response::HTTP_OK, ['Content-Type' => 'text/html; charset=UTF-8']);
    }

    /**
     * A page that never reads its user: the lazy firewall leaves the session closed.
     */
    public function publicPage(): Response
    {
        return new Response('<!doctype html><title>Public</title>', Response::HTTP_OK, ['Content-Type' => 'text/html; charset=UTF-8']);
    }

    public function analytics(): JsonResponse
    {
        return new JsonResponse(['page' => 'analytics']);
    }

    public function apiPing(): JsonResponse
    {
        return new JsonResponse(['pong' => true]);
    }

    protected function configureContainer(ContainerConfigurator $container): void
    {
        $container->extension('framework', [
            'secret' => 'test-secret',
            'test' => true,
            'http_method_override' => false,
            'handle_all_throwables' => true,
            'session' => ['storage_factory_id' => 'session.storage.factory.mock_file'],
            'router' => ['utf8' => true],
            'php_errors' => ['log' => true],
        ]);
        $container->extension('doctrine', [
            'dbal' => ['url' => '%env(DATABASE_URL)%', 'server_version' => '17'],
            'orm' => [
                'mappings' => [
                    'Test' => ['type' => 'attribute', 'is_bundle' => false, 'dir' => __DIR__.'/Entity', 'prefix' => 'Issl\AnalyticsBundle\Tests\Support\Entity'],
                ],
            ],
        ]);
        $container->extension('security', [
            'providers' => ['users' => ['entity' => ['class' => TestUser::class, 'property' => 'username']]],
            'firewalls' => [
                'api' => ['pattern' => '^/api/', 'stateless' => true, 'provider' => 'users', 'custom_authenticators' => [TestAuthenticator::class]],
                'main' => ['lazy' => true, 'provider' => 'users', 'custom_authenticators' => [TestAuthenticator::class], 'logout' => ['path' => 'logout']],
            ],
            'access_control' => [
                ['path' => '^/admin', 'roles' => 'ROLE_SUPER_ADMIN'],
            ],
        ]);
        $container->extension('issl_analytics', [
            'user_class' => TestUser::class,
            'dashboard_route' => 'admin_analytics',
        ]);

        $services = $container->services();
        $services->set('logger', TestLogger::class)->public();
        $services->set(TestAuthenticator::class);
        $services->set(TestCounters::class)->autoconfigure();
        // As an app's controller would have it.
        $services->alias('test.analytics_dashboard', AnalyticsDashboard::class)->public();
    }

    protected function configureRoutes(RoutingConfigurator $routes): void
    {
        $routes->add('page', '/')->controller([self::class, 'page']);
        $routes->add('public', '/public')->controller([self::class, 'publicPage']);
        $routes->add('admin_analytics', '/admin/analytics')->controller([self::class, 'analytics']);
        $routes->add('api_ping', '/api/ping')->controller([self::class, 'apiPing']);
        $routes->add('logout', '/logout')->methods(['GET']);
    }
}
