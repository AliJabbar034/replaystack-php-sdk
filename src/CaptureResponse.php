<?php

declare(strict_types=1);

namespace ReplayStack\Sdk;

final class CaptureResponse
{
    /**
     * @param array<string, mixed>|null $data
     */
    public function __construct(
        public readonly bool $success,
        public readonly ?string $message = null,
        public readonly ?array $data = null,
    ) {
    }
}
