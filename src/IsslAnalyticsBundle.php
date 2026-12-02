<?php

declare(strict_types=1);

namespace Issl\AnalyticsBundle;

use Issl\AnalyticsBundle\Command\PurgeAnalyticsCommand;
use Issl\AnalyticsBundle\Dashboard\AnalyticsDashboard;
use Issl\AnalyticsBundle\Dashboard\AnalyticsRepository;
use Issl\AnalyticsBundle\Dashboard\CounterProviderInterface;
use Issl\AnalyticsBundle\Dashboard\UserTable;
use Issl\AnalyticsBundle\Entity\TrackedUser;
use Issl\AnalyticsBundle\EventSubscriber\AnalyticsSubscriber;
use Issl\AnalyticsBundle\Recording\AnalyticsRecorder;
use Issl\AnalyticsBundle\Recording\UserIds;
use Issl\AnalyticsBundle\Traffic\TrafficClassifier;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;

use function Symfony\Component\DependencyInjection\Loader\Configurator\service;
use function Symfony\Component\DependencyInjection\Loader\Configurator\tagged_iterator;

/**
 * Admin analytics: see README.md for the setup.
 *
 * @phpstan-type AnalyticsConfig array{
 *     user_class: class-string,
 *     user_name_field: string,
 *     user_created_field: ?string,
 *     dashboard_route: ?string,
 *     ignored_paths: list<string>,
 *     retention_days: int,
 * }
 */
final class IsslAnalyticsBundle extends AbstractBundle
{
    public const string ALIAS = 'issl_analytics';
    public const string COUNTER_PROVIDER_TAG = 'issl_analytics.counter_provider';

    protected string $extensionAlias = self::ALIAS;

    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->children()
                ->scalarNode('user_class')
                    ->info('The app\'s user entity: the visits and sign-ins point to it, and the page counts the accounts.')
                    ->isRequired()->cannotBeEmpty()
                ->end()
                ->scalarNode('user_name_field')
                    ->info('The field of the user entity shown in the recent sign-ins.')
                    ->defaultValue('username')->cannotBeEmpty()
                ->end()
                ->scalarNode('user_created_field')
                    ->info('The field of the user entity holding its creation date, for the new accounts; null leaves them out.')
                    ->defaultValue('createdAt')
                ->end()
                ->scalarNode('dashboard_route')
                    ->info('The route of the app\'s analytics page: its successful views are not counted.')
                    ->defaultNull()
                ->end()
                ->arrayNode('ignored_paths')
                    ->info('Path prefixes never recorded: the debug tooling, and the assets PHP serves in dev only.')
                    ->scalarPrototype()->end()
                    ->defaultValue(['/_profiler', '/_wdt', '/_error', '/assets/'])
                ->end()
                ->integerNode('retention_days')
                    ->info('issl:analytics:purge deletes the rows older than this, unless told otherwise.')
                    ->defaultValue(365)->min(1)
                ->end()
            ->end();
    }

    /**
     * The two tables' mapping, and their link to the app's user entity.
     */
    public function prependExtension(ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $userClass = null;
        foreach ($builder->getExtensionConfig(self::ALIAS) as $config) {
            if (\is_array($config) && \is_string($config['user_class'] ?? null)) {
                $userClass = $config['user_class'];
            }
        }

        $builder->prependExtensionConfig('doctrine', [
            'orm' => [
                'mappings' => [
                    'IsslAnalyticsBundle' => [
                        'type' => 'attribute',
                        'is_bundle' => false,
                        'dir' => __DIR__.'/Entity',
                        'prefix' => 'Issl\AnalyticsBundle\Entity',
                        'alias' => 'IsslAnalytics',
                    ],
                ],
                'resolve_target_entities' => null === $userClass ? [] : [TrackedUser::class => $userClass],
            ],
        ]);
    }

    /**
     * @param array<mixed> $config
     */
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        /** @var AnalyticsConfig $config */
        $services = $container->services();

        $services->set('issl_analytics.classifier', TrafficClassifier::class);
        $services->alias(TrafficClassifier::class, 'issl_analytics.classifier');

        $services->set('issl_analytics.user_ids', UserIds::class)
            ->args([service('doctrine'), $config['user_class']]);

        $services->set('issl_analytics.recorder', AnalyticsRecorder::class)
            ->args([
                service('database_connection'),
                service('issl_analytics.classifier'),
                service('issl_analytics.user_ids'),
                service('clock'),
                service('logger')->nullOnInvalid(),
                '%kernel.secret%',
            ]);

        // A global subscriber: the security bundle copies its sign-in and
        // sign-out listeners to every firewall.
        $services->set('issl_analytics.subscriber', AnalyticsSubscriber::class)
            ->args([
                service('issl_analytics.recorder'),
                service('security.helper'),
                service('security.untracked_token_storage'),
                $config['dashboard_route'],
                $config['ignored_paths'],
            ])
            ->tag('kernel.event_subscriber');

        $services->set('issl_analytics.user_table', UserTable::class)
            ->args([
                service('doctrine'),
                $config['user_class'],
                $config['user_name_field'],
                $config['user_created_field'],
            ]);

        $services->set('issl_analytics.repository', AnalyticsRepository::class)
            ->args([service('database_connection'), service('issl_analytics.user_table')]);

        $services->set('issl_analytics.dashboard', AnalyticsDashboard::class)
            ->args([service('issl_analytics.repository'), tagged_iterator(self::COUNTER_PROVIDER_TAG), service('clock')]);
        $services->alias(AnalyticsDashboard::class, 'issl_analytics.dashboard');

        $services->set('issl_analytics.purge_command', PurgeAnalyticsCommand::class)
            ->args([service('issl_analytics.repository'), service('clock'), $config['retention_days']])
            ->tag('console.command');

        $builder->registerForAutoconfiguration(CounterProviderInterface::class)
            ->addTag(self::COUNTER_PROVIDER_TAG);
    }
}
