<?php

declare(strict_types=1);

namespace Tests\Support\AiConnector;

use App\Http\Controllers\AiConnector\OAuthRegister;
use App\Http\Controllers\AiConnector\OAuthToken;
use App\Http\Middleware\McpRateLimit;
use App\Mcp\ConnectorTool;
use App\Mcp\McpEndpoint;
use App\Mcp\Tools\WhoamiTool;
use App\Services\AiConnector\AiConnectorConfig;
use App\Services\AiConnector\ArgumentRedactor;
use App\Services\AiConnector\BearerTokenValidator;
use App\Services\AiConnector\ClientRegistration;
use App\Services\AiConnector\Entities\UserEntity;
use App\Services\AiConnector\OAuthServers;
use App\Services\Auth\User;
use Nyholm\Psr7\Response;
use Nyholm\Psr7\ServerRequest;
use Psr\Http\Message\ResponseInterface;

/** The connector wired with in-memory storage and a real `league/oauth2-server` (keys are generated once per run). */
final class ConnectorFixture
{
    public const string BASE_URL = 'https://app.test';
    public const string REDIRECT = 'https://claude.ai/api/mcp/auth_callback';

    private static ?string $privateKey = null;
    private static ?string $publicKey = null;

    public FixedClock $clock;
    public InMemoryUsers $users;
    public InMemoryOAuthStore $store;
    public InMemoryAuditLog $audit;
    public InMemoryRateLimiter $limiter;
    public AiConnectorConfig $config;
    public OAuthServers $servers;
    public User $user;

    /** @param list<callable(self): ConnectorTool> $extraTools builders, so a tool can share this fixture's users, audit log and clock */
    public function __construct(private readonly array $extraTools = [], bool $enabled = true, int $rateLimit = 60) {
        if (self::$privateKey === null) {
            $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
            assert($key !== false);
            openssl_pkey_export($key, $private);
            $details = openssl_pkey_get_details($key);
            assert(is_array($details) && is_string($details['key']));
            self::$privateKey = (string) $private;
            self::$publicKey = $details['key'];
        }
        $this->clock = new FixedClock();
        $this->users = new InMemoryUsers();
        $this->user = $this->users->create('jana@example.test', 'Jana Nováková', 'hash');
        $this->store = new InMemoryOAuthStore($this->clock);
        $this->audit = new InMemoryAuditLog();
        $this->limiter = new InMemoryRateLimiter();
        $this->config = new AiConnectorConfig(
            enabled: $enabled,
            baseUrl: self::BASE_URL,
            privateKey: (string) self::$privateKey,
            publicKey: (string) self::$publicKey,
            encryptionKey: str_repeat('k', 40),
            rateLimitPerMinute: $rateLimit,
        );
        $this->servers = new OAuthServers($this->config, $this->store);
    }

    /** @return array<string, mixed> */
    public function registerClient(string $redirect = self::REDIRECT): array {
        $controller = new OAuthRegister(new ClientRegistration($this->config, $this->store, $this->clock), new InMemoryRateLimiter());
        $response = $controller->register($this->json('POST', '/oauth/register', ['client_name' => 'Claude', 'redirect_uris' => [$redirect]]));

        return self::decode($response);
    }

    /**
     * Approves an authorization request with PKCE as a person and returns the code with what the exchange needs.
     *
     * @param list<string> $scopes
     *
     * @return array{client_id: string, verifier: string, code: string}
     */
    public function issueCode(array $scopes = ['content:read', 'content:write'], ?User $user = null): array {
        $client = $this->registerClient();
        $verifier = bin2hex(random_bytes(32));
        $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
        $request = new ServerRequest('GET', self::BASE_URL . '/oauth/authorize')->withQueryParams([
            'response_type'         => 'code',
            'client_id'             => $client['client_id'],
            'redirect_uri'          => self::REDIRECT,
            'scope'                 => implode(' ', $scopes),
            'state'                 => 'xyz',
            'code_challenge'        => $challenge,
            'code_challenge_method' => 'S256',
        ]);
        $authorization = $this->servers->authorization()->validateAuthorizationRequest($request);
        $authorization->setUser(new UserEntity(($user ?? $this->user)->id));
        $authorization->setAuthorizationApproved(true);
        $redirect = $this->servers->authorization()->completeAuthorizationRequest($authorization, new Response())->getHeaderLine('Location');
        parse_str((string) parse_url($redirect, PHP_URL_QUERY), $query);

        return ['client_id' => (string) $client['client_id'], 'verifier' => $verifier, 'code' => (string) $query['code']];
    }

    /**
     * @param array{client_id: string, verifier: string, code: string} $issued
     *
     * @return array<string, mixed>
     */
    public function exchangeCode(array $issued): array {
        $response = new OAuthToken($this->servers)->token($this->form('/oauth/token', [
            'grant_type'    => 'authorization_code',
            'client_id'     => $issued['client_id'],
            'redirect_uri'  => self::REDIRECT,
            'code'          => $issued['code'],
            'code_verifier' => $issued['verifier'],
        ]));

        return self::decode($response);
    }

    /** @return array<string, mixed> */
    public function refresh(string $clientId, string $refreshToken): array {
        return self::decode(new OAuthToken($this->servers)->token($this->form('/oauth/token', [
            'grant_type' => 'refresh_token', 'client_id' => $clientId, 'refresh_token' => $refreshToken,
        ])));
    }

    /**
     * Runs the whole authorization code flow with PKCE as a person who approves, and returns the token response.
     *
     * @param list<string> $scopes
     *
     * @return array<string, mixed>
     */
    public function connect(array $scopes = ['content:read', 'content:write'], ?User $user = null): array {
        $issued = $this->issueCode($scopes, $user);
        $tokens = $this->exchangeCode($issued);
        $tokens['client_id'] = $issued['client_id'];

        return $tokens;
    }

    public function mcp(?string $accessToken, string $method, mixed $params = null, int $id = 1): ResponseInterface {
        $request = $this->json('POST', '/mcp', ['jsonrpc' => '2.0', 'id' => $id, 'method' => $method] + ($params === null ? [] : ['params' => $params]))
            ->withHeader('Accept', 'application/json, text/event-stream')
            ->withHeader('Host', 'app.test');
        if ($accessToken !== null) {
            $request = $request->withHeader('Authorization', 'Bearer ' . $accessToken);
        }

        return $this->endpoint()->handle($request);
    }

    public function endpoint(): McpEndpoint {
        $validator = new BearerTokenValidator($this->servers, $this->store, $this->users, $this->clock);

        return new McpEndpoint(
            $this->config,
            $validator,
            new McpRateLimit($this->config, $this->limiter),
            [new WhoamiTool($this->users, $this->audit, new ArgumentRedactor(), $this->clock), ...array_map(fn (callable $build): ConnectorTool => $build($this), $this->extraTools)],
        );
    }

    /** @param array<string, mixed> $data */
    public function json(string $method, string $path, array $data): ServerRequest {
        return new ServerRequest($method, self::BASE_URL . $path, ['Content-Type' => 'application/json'], json_encode($data, JSON_THROW_ON_ERROR));
    }

    /** @param array<string, mixed> $data */
    public function form(string $path, array $data): ServerRequest {
        return new ServerRequest('POST', self::BASE_URL . $path, ['Content-Type' => 'application/x-www-form-urlencoded'], http_build_query($data));
    }

    /** @return array<string, mixed> */
    public static function decode(ResponseInterface $response): array {
        $body = (string) $response->getBody();
        if (str_contains($response->getHeaderLine('Content-Type'), 'text/event-stream')) {
            $body = preg_match('/^data: (.*)$/m', $body, $m) === 1 ? $m[1] : '';
        }
        $data = json_decode($body, true);

        return is_array($data) ? $data : [];
    }
}
