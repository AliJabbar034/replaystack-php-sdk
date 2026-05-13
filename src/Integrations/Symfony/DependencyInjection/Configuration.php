<?php

declare(strict_types=1);

namespace ReplayStack\Sdk\Integrations\Symfony\DependencyInjection;

use Symfony\Component\Config\Definition\Builder\TreeBuilder;
use Symfony\Component\Config\Definition\ConfigurationInterface;

final class Configuration implements ConfigurationInterface
{
    public function getConfigTreeBuilder(): TreeBuilder
    {
        $treeBuilder = new TreeBuilder('replaystack');
        $root = $treeBuilder->getRootNode();

        $root
            ->children()
                ->scalarNode('api_key')->defaultNull()->end()
                ->scalarNode('endpoint')->defaultNull()->end()
                ->scalarNode('ingest_url')->defaultNull()->end()
                ->scalarNode('service_name')->defaultNull()->end()
                ->scalarNode('environment')->defaultNull()->end()
                ->scalarNode('app_version')->defaultNull()->end()
                ->scalarNode('commit_hash')->defaultNull()->end()
                ->booleanNode('enabled')->defaultNull()->end()
                ->floatNode('timeout_seconds')->defaultNull()->end()
                ->integerNode('max_retries')->defaultNull()->end()
                ->floatNode('sample_rate')->defaultNull()->end()
                ->booleanNode('capture_success')->defaultNull()->end()
                ->integerNode('max_payload_bytes')->defaultNull()->end()
                ->arrayNode('mask_fields')->scalarPrototype()->end()->end()
                ->arrayNode('ignored_paths')->scalarPrototype()->end()->end()
                ->integerNode('max_breadcrumbs')->defaultNull()->end()
                ->integerNode('offline_queue_max')->defaultNull()->end()
                ->floatNode('flush_interval_seconds')->defaultNull()->end()
                ->booleanNode('flush_on_shutdown')->defaultNull()->end()
                ->arrayNode('middleware')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->booleanNode('enabled')->defaultTrue()->end()
                        ->arrayNode('ignored_paths')
                            ->defaultValue(['/health', '/metrics', '/favicon.ico'])
                            ->scalarPrototype()->end()
                        ->end()
                    ->end()
                ->end()
            ->end();

        return $treeBuilder;
    }
}
