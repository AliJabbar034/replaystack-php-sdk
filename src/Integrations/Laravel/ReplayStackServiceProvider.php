<?php

declare(strict_types=1);

namespace ReplayStack\Sdk\Integrations\Laravel;

use Illuminate\Contracts\Container\Container;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Support\ServiceProvider;
use ReplayStack\Sdk\Config;
use ReplayStack\Sdk\ReplayStack;
use ReplayStack\Sdk\Runtime\ProcessGuards;

/**
 * Laravel service provider for ReplayStack.
 *
 * - Publishes `config/replaystack.php`
 * - Binds `ReplayStack::class` and the `replaystack` alias as singletons
 * - Optionally registers the global HTTP middleware
 * - Reports unhandled exceptions and queue failures
 */
final class ReplayStackServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../../../config/replaystack.php', 'replaystack');

        $this->app->singleton(ReplayStack::class, function (Container $app): ReplayStack {
            /** @var array<string, mixed> $config */
            $config = $app['config']->get('replaystack', []);
            return self::buildClient($config);
        });
        $this->app->alias(ReplayStack::class, 'replaystack');
    }

    public function boot(): void
    {
        $this->publishes([
            __DIR__ . '/../../../config/replaystack.php' => function_exists('config_path')
                ? config_path('replaystack.php')
                : base_path('config/replaystack.php'),
        ], 'replaystack-config');

        if (!$this->app->runningInConsole() && (bool) $this->app['config']->get('replaystack.middleware.enabled', true)) {
            /** @var HttpKernel $kernel */
            $kernel = $this->app->make(HttpKernel::class);
            if (method_exists($kernel, 'prependMiddleware')) {
                $kernel->prependMiddleware(ReplayStackMiddleware::class);
            }
        }

        if ((bool) $this->app['config']->get('replaystack.process_guards', true)) {
            ProcessGuards::install($this->app->make(ReplayStack::class));
        }
    }

    /**
     * @param array<string, mixed> $rawConfig
     */
    public static function buildClient(array $rawConfig): ReplayStack
    {
        $cfg = new Config(
            apiKey: $rawConfig['api_key'] ?? null,
            endpoint: $rawConfig['endpoint'] ?? null,
            ingestUrl: $rawConfig['ingest_url'] ?? null,
            serviceName: $rawConfig['service_name'] ?? null,
            environment: $rawConfig['environment'] ?? null,
            appVersion: $rawConfig['app_version'] ?? null,
            commitHash: $rawConfig['commit_hash'] ?? null,
            enabled: $rawConfig['enabled'] ?? null,
            timeoutSeconds: isset($rawConfig['timeout_seconds']) ? (float) $rawConfig['timeout_seconds'] : null,
            maxRetries: isset($rawConfig['max_retries']) ? (int) $rawConfig['max_retries'] : null,
            sampleRate: isset($rawConfig['sample_rate']) ? (float) $rawConfig['sample_rate'] : null,
            captureSuccess: $rawConfig['capture_success'] ?? null,
            maxPayloadBytes: isset($rawConfig['max_payload_bytes']) ? (int) $rawConfig['max_payload_bytes'] : null,
            maskFields: $rawConfig['mask_fields'] ?? null,
            ignoredPaths: $rawConfig['ignored_paths'] ?? null,
            maxBreadcrumbs: isset($rawConfig['max_breadcrumbs']) ? (int) $rawConfig['max_breadcrumbs'] : null,
            offlineQueueMax: isset($rawConfig['offline_queue_max']) ? (int) $rawConfig['offline_queue_max'] : null,
            flushIntervalSeconds: isset($rawConfig['flush_interval_seconds']) ? (float) $rawConfig['flush_interval_seconds'] : null,
            flushOnShutdown: $rawConfig['flush_on_shutdown'] ?? null,
        );
        return new ReplayStack($cfg);
    }
}
