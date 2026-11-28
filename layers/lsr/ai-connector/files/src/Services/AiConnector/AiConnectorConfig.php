<?php

declare(strict_types=1);

namespace App\Services\AiConnector;

/**
 * Settings of the AI connector, read from the environment once. Key material is a deploy secret and never lives in the
 * repository: AI_CONNECTOR_PRIVATE_KEY and AI_CONNECTOR_PUBLIC_KEY (RSA, PEM) and AI_CONNECTOR_ENCRYPTION_KEY
 * (a long random string); `php bin/console ai-connector:generate-keys` prints a set.
 */
final readonly class AiConnectorConfig
{
    public const string MCP_PATH = '/mcp';
    public const array DEFAULT_REDIRECT_DOMAINS = ['claude.ai', 'claude.com', 'chatgpt.com', 'chat.openai.com', 'platform.openai.com'];

    /** @param list<string> $redirectDomains */
    public function __construct(
        public bool $enabled,
        public string $baseUrl,
        public array $redirectDomains = self::DEFAULT_REDIRECT_DOMAINS,
        public string $privateKey = '',
        public string $publicKey = '',
        public string $encryptionKey = '',
        public string $accessTokenTtl = 'PT1H',
        public string $refreshTokenTtl = 'P30D',
        public int $rateLimitPerMinute = 60,
    ) {
    }

    /** @param array<string, string|false|null> $environment */
    public static function fromEnvironment(?array $environment = null): self {
        $read = static function (string $name, string $default = '') use ($environment): string {
            $value = $environment !== null ? ($environment[$name] ?? null) : ($_ENV[$name] ?? $_SERVER[$name] ?? getenv($name));

            return is_string($value) && $value !== '' ? $value : $default;
        };
        $domains = array_values(array_filter(array_map(
            static fn (string $domain): string => strtolower(trim($domain)),
            explode(',', $read('AI_CONNECTOR_REDIRECT_DOMAINS', implode(',', self::DEFAULT_REDIRECT_DOMAINS))),
        ), static fn (string $domain): bool => $domain !== ''));
        $limit = filter_var($read('AI_CONNECTOR_RATE_LIMIT', '60'), FILTER_VALIDATE_INT);

        return new self(
            enabled: filter_var($read('AI_CONNECTOR_ENABLED', 'false'), FILTER_VALIDATE_BOOL),
            baseUrl: rtrim($read('APP_URL', 'http://localhost'), '/'),
            redirectDomains: $domains,
            // Keys travel through single-line environment values, so a literal \n stands for a line break.
            privateKey: str_replace('\n', "\n", $read('AI_CONNECTOR_PRIVATE_KEY')),
            publicKey: str_replace('\n', "\n", $read('AI_CONNECTOR_PUBLIC_KEY')),
            encryptionKey: $read('AI_CONNECTOR_ENCRYPTION_KEY'),
            rateLimitPerMinute: is_int($limit) && $limit > 0 ? $limit : 60,
        );
    }

    public function hasKeys(): bool {
        return $this->privateKey !== '' && $this->publicKey !== '' && strlen($this->encryptionKey) >= 32;
    }

    public function mcpUrl(): string {
        return $this->baseUrl . self::MCP_PATH;
    }
}
