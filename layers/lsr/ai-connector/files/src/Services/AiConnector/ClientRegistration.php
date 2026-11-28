<?php

declare(strict_types=1);

namespace App\Services\AiConnector;

use Psr\Clock\ClockInterface;

/**
 * Dynamic client registration (RFC 7591) for assistants: public clients (no secret, PKCE) whose redirect URIs all belong
 * to AI_CONNECTOR_REDIRECT_DOMAINS. Anything else in the metadata that this server does not support is refused.
 */
final readonly class ClientRegistration
{
    private const int MAX_REDIRECT_URIS = 5;
    private const int UNUSED_CLIENT_DAYS = 1;
    private const array GRANT_TYPES = ['authorization_code', 'refresh_token'];

    private RedirectPolicy $policy;

    public function __construct(
        AiConnectorConfig $config,
        private OAuthStore $store,
        private ClockInterface $clock,
    ) {
        $this->policy = new RedirectPolicy($config->redirectDomains);
    }

    /** @param array<array-key, mixed> $metadata the decoded JSON body */
    public function register(array $metadata): RegistrationResult {
        $uris = $metadata['redirect_uris'] ?? null;
        if ( ! is_array($uris) || $uris === [] || ! array_is_list($uris) || count($uris) > self::MAX_REDIRECT_URIS) {
            return self::error('invalid_redirect_uri', 'redirect_uris must be a list of 1 to ' . self::MAX_REDIRECT_URIS . ' URIs.');
        }
        foreach ($uris as $uri) {
            if ( ! is_string($uri) || ! $this->policy->allows($uri)) {
                return self::error('invalid_redirect_uri', 'A redirect URI is not on the list of allowed assistants.');
            }
        }
        /** @var list<string> $uris */
        $method = $metadata['token_endpoint_auth_method'] ?? 'none';
        if ($method !== 'none') {
            return self::error('invalid_client_metadata', 'Only public clients (token_endpoint_auth_method "none") are supported.');
        }
        $grantTypes = $metadata['grant_types'] ?? ['authorization_code'];
        if ( ! self::isSubsetOf($grantTypes, self::GRANT_TYPES) || ! in_array('authorization_code', $grantTypes, true)) {
            return self::error('invalid_client_metadata', 'grant_types must be authorization_code and optionally refresh_token.');
        }
        if ( ! self::isSubsetOf($metadata['response_types'] ?? ['code'], ['code'])) {
            return self::error('invalid_client_metadata', 'Only the "code" response type is supported.');
        }
        $scope = $metadata['scope'] ?? implode(' ', ConnectorScope::values());
        if ( ! is_string($scope) || ! self::allKnownScopes($scope)) {
            return self::error('invalid_client_metadata', 'scope may contain only ' . implode(' and ', ConnectorScope::values()) . '.');
        }
        $name = $metadata['client_name'] ?? 'Assistant';
        $name = is_string($name) ? trim((string) preg_replace('/[\x00-\x1f\x7f]+/u', ' ', $name)) : '';
        if ($name === '' || mb_strlen($name) > 120) {
            return self::error('invalid_client_metadata', 'client_name must be 1 to 120 characters.');
        }

        $now = $this->clock->now();
        // Registration is open, so clients that never got a token are swept here instead of by a scheduled job.
        $this->store->purgeUnusedClients($now->modify('-' . self::UNUSED_CLIENT_DAYS . ' day'));
        $client = $this->store->registerClient($name, $uris, $now);

        return new RegistrationResult(201, [
            'client_id'                  => $client->getIdentifier(),
            'client_id_issued_at'        => $now->getTimestamp(),
            'client_name'                => $name,
            'redirect_uris'              => $uris,
            'grant_types'                => $grantTypes,
            'response_types'             => ['code'],
            'token_endpoint_auth_method' => 'none',
            'scope'                      => $scope,
        ]);
    }

    /**
     * @param list<string> $allowed
     *
     * @phpstan-assert-if-true list<string> $value
     */
    private static function isSubsetOf(mixed $value, array $allowed): bool {
        if ( ! is_array($value) || $value === [] || ! array_is_list($value)) {
            return false;
        }
        foreach ($value as $item) {
            if ( ! is_string($item) || ! in_array($item, $allowed, true)) {
                return false;
            }
        }

        return true;
    }

    private static function allKnownScopes(string $scope): bool {
        foreach (array_filter(explode(' ', $scope)) as $item) {
            if (ConnectorScope::tryFrom($item) === null) {
                return false;
            }
        }

        return true;
    }

    private static function error(string $error, string $description): RegistrationResult {
        return new RegistrationResult(400, ['error' => $error, 'error_description' => $description]);
    }
}
