# Changelog

All notable changes to the ReplayStack PHP SDK will be documented in this file.
The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [1.0.3] - 2026-05-14

### Changed
- `composer.json` support/homepage URLs aligned with the canonical GitHub repo and `replaystack.co`.
- README Packagist badge and docs link for `replaystack/sdk`.
- `ReplayStack::SDK_VERSION` and Direct API doc table set to **1.0.3** for accurate `x-replaystack-sdk-version` headers.

## [1.0.2] - 2026-05-13

### Added
- Initial public release with feature parity to `replaystack/sdk` (TS) and `replaystack-sdk` (Python).
- Core `ReplayStack\Sdk\ReplayStack` client with:
    - `captureEvent`, `captureException`, `addBreadcrumb`, `flush`, `close`
    - Offline queue with retry, queue-drop hook, and shutdown-flush
    - Auth-mode detection (`bearer`, `basic`, `api_key`, `cookie`, `other`, `none`)
    - Sensitive-data masking with circular-reference handling
    - UTF-8-safe payload truncation
    - Probabilistic sampling
    - Per-request breadcrumb scope (`BreadcrumbScope::run(...)`)
- Framework integrations:
    - Laravel (`ReplayStackServiceProvider`, `ReplayStackMiddleware`, `ReplayStack` facade, package discovery)
    - Symfony (`ReplayStackBundle`, DI extension, `ReplayStackEventSubscriber`)
    - Slim (PSR-15 wrapper around the generic middleware)
    - Generic PSR-15 (`ReplayStack\Sdk\Integrations\Psr15\ReplayStackMiddleware`)
- Runtime guards: `ProcessGuards::install` registers `set_exception_handler`,
  fatal-error handler via `register_shutdown_function`, and graceful FPM flush.
- Pluggable transport: `TransportInterface` with default `CurlTransport`
  (zero third-party deps).

[1.0.3]: https://github.com/AliJabbar034/replaystack-php-sdk/releases/tag/v1.0.3
[1.0.2]: https://github.com/AliJabbar034/replaystack-php-sdk/releases/tag/v1.0.2
