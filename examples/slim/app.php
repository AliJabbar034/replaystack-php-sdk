<?php

declare(strict_types=1);

require __DIR__ . '/../../vendor/autoload.php';

use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use ReplayStack\Sdk\Config;
use ReplayStack\Sdk\Integrations\Psr15\MiddlewareOptions;
use ReplayStack\Sdk\Integrations\Slim\ReplayStackMiddleware;
use ReplayStack\Sdk\ReplayStack;
use ReplayStack\Sdk\Runtime\ProcessGuards;
use Slim\Factory\AppFactory;

$client = new ReplayStack(new Config(
    apiKey: getenv('REPLAYSTACK_API_KEY') ?: 'rs_live_REPLACE_ME',
    serviceName: 'slim-demo',
    environment: getenv('APP_ENV') ?: 'development',
));

ProcessGuards::install($client);

$app = AppFactory::create();
$app->addRoutingMiddleware();

$app->add(new ReplayStackMiddleware($client, new MiddlewareOptions(
    ignoredPaths: ['/health', '/internal/*'],
)));

$app->get('/', function (Request $request, Response $response): Response {
    $response->getBody()->write(json_encode(['hello' => 'replaystack']) ?: '');
    return $response->withHeader('Content-Type', 'application/json');
});

$app->get('/boom', function (Request $request, Response $response): Response {
    throw new RuntimeException('boom');
});

$app->run();
