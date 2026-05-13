<?php

declare(strict_types=1);

namespace ReplayStack\Sdk;

final class StackFrame
{
    public function __construct(
        public readonly ?string $functionName = null,
        public readonly ?string $fileName = null,
        public readonly ?int $lineNumber = null,
        public readonly ?int $columnNumber = null,
        public readonly ?string $raw = null,
    ) {
    }

    /**
     * Serialize to the camelCase wire format expected by the backend.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $out = [];
        if ($this->functionName !== null) {
            $out['functionName'] = $this->functionName;
        }
        if ($this->fileName !== null) {
            $out['fileName'] = $this->fileName;
        }
        if ($this->lineNumber !== null) {
            $out['lineNumber'] = $this->lineNumber;
        }
        if ($this->columnNumber !== null) {
            $out['columnNumber'] = $this->columnNumber;
        }
        if ($this->raw !== null) {
            $out['raw'] = $this->raw;
        }
        return $out;
    }
}
