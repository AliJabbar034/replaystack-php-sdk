<?php

declare(strict_types=1);

namespace ReplayStack\Sdk\Transport;

final class TransportResponse
{
    public function __construct(
        public readonly int $statusCode,
        public readonly string $body,
    ) {
    }

    /**
     * @return array<string, mixed>|null
     */
    public function decodeJson(): ?array
    {
        if ($this->body === '') {
            return null;
        }
        try {
            $decoded = json_decode($this->body, true, 32, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return null;
        }
        return is_array($decoded) ? $decoded : null;
    }

    public function isOk(): bool
    {
        return $this->statusCode >= 200 && $this->statusCode < 300;
    }
}
