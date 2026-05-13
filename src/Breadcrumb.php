<?php

declare(strict_types=1);

namespace ReplayStack\Sdk;

use ReplayStack\Sdk\Enums\LogLevel;

final class Breadcrumb
{
    /**
     * @param array<string, mixed>|null $metadata
     */
    public function __construct(
        public readonly string $message,
        public readonly string $timestamp,
        public readonly ?string $category = null,
        public readonly LogLevel $level = LogLevel::Info,
        public readonly ?array $metadata = null,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $out = [
            'message' => $this->message,
            'timestamp' => $this->timestamp,
            'level' => $this->level->value,
        ];
        if ($this->category !== null) {
            $out['category'] = $this->category;
        }
        if ($this->metadata !== null) {
            $out['metadata'] = $this->metadata;
        }
        return $out;
    }
}
