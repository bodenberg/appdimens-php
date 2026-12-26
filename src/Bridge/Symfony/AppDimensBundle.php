<?php

declare(strict_types=1);

namespace AppDimens\Bridge\Symfony;

use AppDimens\Bridge\Twig\AppDimensExtension;
use AppDimens\Css\Page;
use AppDimens\Custom\StrategyRegistry;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;
use Symfony\Component\HttpKernel\KernelEvents;
use Twig\Environment;

/**
 * Symfony integration. `config/packages/app_dimens.yaml`:
 *
 * ```yaml
 * app_dimens:
 *     strategies: [scaled, auto]
 *     custom: '%kernel.project_dir%/config/dimens.json'
 *     compile_classes: true   # rules for class="p:16sdp" in every HTML response
 * ```
 */
final class AppDimensBundle extends AbstractBundle
{
    protected string $extensionAlias = 'app_dimens';

    public function configure(DefinitionConfigurator $definition): void
    {
        /** @phpstan-ignore method.notFound (the root node is an array node) */
        $definition->rootNode()
            ->children()
                ->arrayNode('strategies')->scalarPrototype()->end()->defaultValue(['scaled'])->end()
                ->scalarNode('custom')->info('Path that ends in .json, or JSON text, with your custom strategies')->defaultNull()->end()
                ->booleanNode('compile_classes')->info('Add variables and class rules to every HTML response')->defaultFalse()->end()
                ->scalarNode('cache')->info('Service id of the cache pool, or null for none')->defaultValue('cache.app')->end()
            ->end();
    }

    /** @param array{strategies: list<string>, custom: ?string, compile_classes: bool, cache: ?string} $config */
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $builder->register(Page::class, Page::class)
            ->setFactory([PageFactory::class, 'create'])
            ->setArguments([
                ['strategies' => $config['strategies'], 'custom' => $config['custom']],
                $config['cache'] === null ? null : new Reference($config['cache']),
            ])
            ->setPublic(true);
        $builder->register(StrategyRegistry::class, StrategyRegistry::class)
            ->setFactory([PageFactory::class, 'registry'])
            ->setArguments([new Reference(Page::class)]);
        if (class_exists(Environment::class)) {
            $builder->register(AppDimensExtension::class, AppDimensExtension::class)
                ->setArguments([new Reference(Page::class)])
                ->addTag('twig.extension');
        }
        if ($config['compile_classes']) {
            $builder->register(CompileDimensListener::class, CompileDimensListener::class)
                ->setArguments([new Reference(Page::class)])
                ->addTag('kernel.event_listener', ['event' => KernelEvents::RESPONSE, 'method' => 'onResponse']);
        }
    }
}
