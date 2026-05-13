<?php

declare(strict_types=1);

namespace ReplayStack\Sdk\Integrations\Symfony\DependencyInjection;

use ReplayStack\Sdk\Config;
use ReplayStack\Sdk\Integrations\Symfony\EventSubscriber\ReplayStackEventSubscriber;
use ReplayStack\Sdk\ReplayStack;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\HttpKernel\DependencyInjection\Extension;

final class ReplayStackExtension extends Extension
{
    public function load(array $configs, ContainerBuilder $container): void
    {
        $configuration = new Configuration();
        $config = $this->processConfiguration($configuration, $configs);

        $clientDef = new Definition(ReplayStack::class);
        $clientDef->setFactory([self::class, 'createClient']);
        $clientDef->setArguments([$config]);
        $clientDef->setPublic(true);
        $container->setDefinition('replaystack.client', $clientDef);
        $container->setAlias(ReplayStack::class, 'replaystack.client');

        if ($config['middleware']['enabled'] ?? true) {
            $subscriberDef = new Definition(ReplayStackEventSubscriber::class);
            $subscriberDef->setArguments([
                new Reference('replaystack.client'),
                $config['middleware']['ignored_paths'] ?? [],
            ]);
            $subscriberDef->addTag('kernel.event_subscriber');
            $container->setDefinition('replaystack.event_subscriber', $subscriberDef);
        }

        unset($configs, $container);
    }

    public function getAlias(): string
    {
        return 'replaystack';
    }

    /**
     * Factory: build the typed Config + client. Used by the DI definition above.
     *
     * @param array<string, mixed> $config
     */
    public static function createClient(array $config): ReplayStack
    {
        $cfg = new Config(
            apiKey: $config['api_key'] ?? null,
            endpoint: $config['endpoint'] ?? null,
            ingestUrl: $config['ingest_url'] ?? null,
            serviceName: $config['service_name'] ?? null,
            environment: $config['environment'] ?? null,
            appVersion: $config['app_version'] ?? null,
            commitHash: $config['commit_hash'] ?? null,
            enabled: $config['enabled'] ?? null,
            timeoutSeconds: isset($config['timeout_seconds']) ? (float) $config['timeout_seconds'] : null,
            maxRetries: isset($config['max_retries']) ? (int) $config['max_retries'] : null,
            sampleRate: isset($config['sample_rate']) ? (float) $config['sample_rate'] : null,
            captureSuccess: $config['capture_success'] ?? null,
            maxPayloadBytes: isset($config['max_payload_bytes']) ? (int) $config['max_payload_bytes'] : null,
            maskFields: $config['mask_fields'] ?? null,
            ignoredPaths: $config['ignored_paths'] ?? null,
            maxBreadcrumbs: isset($config['max_breadcrumbs']) ? (int) $config['max_breadcrumbs'] : null,
            offlineQueueMax: isset($config['offline_queue_max']) ? (int) $config['offline_queue_max'] : null,
            flushIntervalSeconds: isset($config['flush_interval_seconds']) ? (float) $config['flush_interval_seconds'] : null,
            flushOnShutdown: $config['flush_on_shutdown'] ?? null,
        );
        return new ReplayStack($cfg);
    }
}
