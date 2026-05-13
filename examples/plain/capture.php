<?php

declare(strict_types=1);

require __DIR__ . '/../../vendor/autoload.php';

use ReplayStack\Sdk\Config;
use ReplayStack\Sdk\ReplayStack;
use ReplayStack\Sdk\Runtime\ProcessGuards;

$client = new ReplayStack(new Config(
    apiKey: getenv('REPLAYSTACK_API_KEY') ?: 'rs_live_REPLACE_ME',
    serviceName: 'plain-php-demo',
    environment: 'development',
    sampleRate: 1.0,
    onError: static function (Throwable $e): void {
        fwrite(STDERR, '[replaystack] internal error: ' . $e->getMessage() . PHP_EOL);
    },
));

ProcessGuards::install($client);

$client->addBreadcrumb('starting work', category: 'lifecycle');

$client->captureEvent([
    'event_type' => 'custom',
    'endpoint' => '/scripts/capture-demo',
    'status' => 'success',
    'method' => 'CLI',
    'metadata' => ['hostname' => gethostname()],
]);

try {
    throw new RuntimeException('oh no');
} catch (RuntimeException $e) {
    $client->captureException($e, ['endpoint' => '/scripts/capture-demo']);
}

$client->close();

echo "Captured 2 events. Check the ReplayStack dashboard.\n";
