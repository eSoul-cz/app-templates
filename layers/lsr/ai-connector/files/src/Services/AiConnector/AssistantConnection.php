<?php

declare(strict_types=1);

namespace App\Services\AiConnector;

use DateTimeImmutable;

/** One assistant a person has connected: what the "Connected assistants" page lists and revokes. */
final readonly class AssistantConnection
{
    /** @param list<string> $scopes */
    public function __construct(
        public string $clientId,
        public string $name,
        public array $scopes,
        public DateTimeImmutable $connectedAt,
        public ?DateTimeImmutable $lastUsedAt,
    ) {
    }
}
