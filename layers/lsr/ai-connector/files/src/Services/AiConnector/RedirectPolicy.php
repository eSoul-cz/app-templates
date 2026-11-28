<?php

declare(strict_types=1);

namespace App\Services\AiConnector;

/**
 * Which redirect URIs a dynamically registered client may have: HTTPS, no credentials, port or fragment, and a host that
 * is one of AI_CONNECTOR_REDIRECT_DOMAINS or a subdomain of it. Registration is open (anyone can post to it), so this
 * list is what keeps an authorization code from being sent to a stranger's site.
 */
final readonly class RedirectPolicy
{
    /** @param list<string> $domains */
    public function __construct(private array $domains) {
    }

    public function allows(string $uri): bool {
        $parts = parse_url($uri);
        if ($parts === false || ($parts['scheme'] ?? '') !== 'https' || ! isset($parts['host'])) {
            return false;
        }
        if (isset($parts['user']) || isset($parts['pass']) || isset($parts['port']) || isset($parts['fragment'])) {
            return false;
        }
        if (preg_match('/[\x00-\x20\x7f\\\\]/', $uri) === 1) {
            return false;
        }
        $host = strtolower($parts['host']);
        foreach ($this->domains as $domain) {
            if ($host === $domain || str_ends_with($host, '.' . $domain)) {
                return true;
            }
        }

        return false;
    }

    /** True when the host of an Origin header belongs to an allowed domain. */
    public function allowsOrigin(string $origin): bool {
        return $this->allows($origin);
    }
}
