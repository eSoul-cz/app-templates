<?php

declare(strict_types=1);

namespace App\Services\AiConnector;

use DateTimeImmutable;

/** One audited tool call. `arguments` are already redacted. */
final readonly class ToolCallRecord
{
    /** @param array<array-key, mixed> $arguments */
    public function __construct(
        public ?int $userId,
        public ?string $clientId,
        public ?string $tokenId,
        public string $tool,
        public array $arguments,
        public ToolCallStatus $status,
        public int $durationMs,
        public DateTimeImmutable $calledAt,
        public ?string $message = null,
    ) {
    }
}
