<?php

declare(strict_types=1);

namespace Tests\AiConnector;

use App\Http\Controllers\AiConnector\OAuthAuthorize;
use App\Http\Middleware\RequireLogin;
use App\Http\Support\FrameGuard;
use App\Services\Auth\User;
use Nyholm\Psr7\ServerRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Tests\Support\AiConnector\ConnectorFixture;

#[CoversClass(OAuthAuthorize::class)]
#[CoversClass(FrameGuard::class)]
final class OAuthAuthorizeTest extends TestCase
{
    private ConnectorFixture $fixture;
    private OAuthAuthorize $controller;

    protected function setUp(): void {
        $this->fixture = new ConnectorFixture();
        $this->controller = new OAuthAuthorize($this->fixture->servers);
    }

    /**
     * @param array<string, string> $override
     *
     * @return array<string, string>
     */
    private function query(array $override = []): array {
        $client = $this->fixture->registerClient();

        return $override + [
            'response_type'         => 'code',
            'client_id'             => (string) $client['client_id'],
            'redirect_uri'          => ConnectorFixture::REDIRECT,
            'scope'                 => 'content:read',
            'state'                 => 'xyz',
            'code_challenge'        => rtrim(strtr(base64_encode(hash('sha256', 'verifier', true)), '+/', '-_'), '='),
            'code_challenge_method' => 'S256',
        ];
    }

    /** @param array<string, string> $query */
    private function request(string $method, array $query, ?User $user = null, bool $inertia = false, string $decision = ''): ServerRequest {
        $headers = ($inertia ? ['X-Inertia' => 'true'] : []) + ($decision === '' ? [] : ['Content-Type' => 'application/json']);
        $body = $decision === '' ? null : json_encode(['decision' => $decision], JSON_THROW_ON_ERROR);

        return new ServerRequest($method, ConnectorFixture::BASE_URL . '/oauth/authorize?' . http_build_query($query), $headers, $body)
            ->withQueryParams($query)
            ->withAttribute(RequireLogin::USER_ATTRIBUTE, $user ?? $this->fixture->user);
    }

    private function assertNotFramable(ResponseInterface $response): void {
        self::assertSame('DENY', $response->getHeaderLine('X-Frame-Options'));
        self::assertSame("frame-ancestors 'none'", $response->getHeaderLine('Content-Security-Policy'));
    }

    #[Test]
    public function the_plain_code_challenge_method_is_refused_on_the_consent_screen(): void {
        $response = $this->controller->show($this->request('GET', $this->query(['code_challenge_method' => 'plain'])));

        self::assertSame(400, $response->getStatusCode());
        self::assertSame('invalid_request', ConnectorFixture::decode($response)['error']);
        $this->assertNotFramable($response);
    }

    #[Test]
    public function a_missing_code_challenge_method_is_refused_on_the_consent_screen(): void {
        $query = $this->query();
        unset($query['code_challenge_method']);

        self::assertSame(400, $this->controller->show($this->request('GET', $query))->getStatusCode());
    }

    #[Test]
    public function the_plain_or_missing_method_cannot_be_approved_either(): void {
        $plain = $this->controller->decide($this->request('POST', $this->query(['code_challenge_method' => 'plain']), decision: 'approve'));
        $query = $this->query();
        unset($query['code_challenge_method']);
        $missing = $this->controller->decide($this->request('POST', $query, decision: 'approve'));

        self::assertSame(400, $plain->getStatusCode());
        self::assertSame(400, $missing->getStatusCode());
        self::assertSame([], $this->fixture->store->authCodes);
    }

    #[Test]
    public function an_approval_binds_the_code_to_the_signed_in_person_whatever_the_body_says(): void {
        $other = $this->fixture->users->create('petr@example.test', 'Petr', 'hash');
        $request = $this->request('POST', $this->query(), $other, decision: 'approve')
            ->withParsedBody(['decision' => 'approve', 'user_id' => $this->fixture->user->id]);

        $response = $this->controller->decide($request);

        self::assertSame(302, $response->getStatusCode());
        self::assertStringStartsWith(ConnectorFixture::REDIRECT . '?code=', $response->getHeaderLine('Location'));
        self::assertCount(1, $this->fixture->store->authCodes);
        self::assertSame([(string) $other->id], array_column($this->fixture->store->authCodes, 'user'));
        $this->assertNotFramable($response);
    }

    #[Test]
    public function an_inertia_approval_is_a_full_page_redirect_to_the_assistant(): void {
        $response = $this->controller->decide($this->request('POST', $this->query(), inertia: true, decision: 'approve'));

        self::assertSame(409, $response->getStatusCode());
        self::assertStringStartsWith(ConnectorFixture::REDIRECT . '?code=', $response->getHeaderLine('X-Inertia-Location'));
    }

    #[Test]
    public function a_denial_through_inertia_is_a_full_page_redirect_with_the_error_and_the_state(): void {
        $response = $this->controller->decide($this->request('POST', $this->query(), inertia: true, decision: 'deny'));

        self::assertSame(409, $response->getStatusCode());
        self::assertSame('', $response->getHeaderLine('Location'));
        $location = $response->getHeaderLine('X-Inertia-Location');
        self::assertStringStartsWith(ConnectorFixture::REDIRECT, $location);
        parse_str((string) parse_url($location, PHP_URL_QUERY), $params);
        self::assertSame('access_denied', $params['error']);
        self::assertSame('xyz', $params['state']);
        self::assertSame([], $this->fixture->store->authCodes);
        $this->assertNotFramable($response);
    }

    #[Test]
    public function a_denial_by_a_plain_form_post_is_a_redirect(): void {
        $response = $this->controller->decide($this->request('POST', $this->query(), decision: 'deny'));

        self::assertSame(302, $response->getStatusCode());
        self::assertStringContainsString('error=access_denied', $response->getHeaderLine('Location'));
    }
}
