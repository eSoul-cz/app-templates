<?php

declare(strict_types=1);

namespace Tests\Auth;

use App\Http\Controllers\Auth\Login;
use App\Http\Controllers\Auth\Logout;
use App\Http\Middleware\RequireLogin;
use App\Services\Auth\Authenticator;
use App\Services\Auth\PasswordHasher;
use App\Services\Auth\SafeRedirect;
use Nyholm\Psr7\Response;
use Nyholm\Psr7\ServerRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Tests\Support\AiConnector\FixedClock;
use Tests\Support\AiConnector\InMemoryLoginSessions;
use Tests\Support\AiConnector\InMemoryLoginThrottle;
use Tests\Support\AiConnector\InMemoryUsers;

#[CoversClass(Login::class)]
#[CoversClass(Logout::class)]
#[CoversClass(RequireLogin::class)]
#[CoversClass(SafeRedirect::class)]
final class LoginControllerTest extends TestCase
{
    private Authenticator $authenticator;

    protected function setUp(): void {
        $hasher = new PasswordHasher();
        $users = new InMemoryUsers();
        $users->create('jana@example.test', 'Jana', $hasher->hash('correct horse battery'));
        $this->authenticator = new Authenticator($users, $hasher, new InMemoryLoginSessions(), new InMemoryLoginThrottle(), new FixedClock());
    }

    private function post(array $fields, string $scheme = 'https'): ServerRequestInterface {
        return new ServerRequest('POST', $scheme . '://app.test/login', ['Content-Type' => 'application/json', 'X-Inertia' => 'true'], json_encode($fields, JSON_THROW_ON_ERROR), serverParams: ['REMOTE_ADDR' => '203.0.113.5']);
    }

    #[Test]
    public function a_successful_sign_in_redirects_and_sets_the_session_cookie(): void {
        $response = new Login($this->authenticator)->submit($this->post(['email' => 'jana@example.test', 'password' => 'correct horse battery', 'next' => '/oauth/authorize?client_id=1']));

        self::assertSame(303, $response->getStatusCode());
        self::assertSame('/oauth/authorize?client_id=1', $response->getHeaderLine('Location'));
        self::assertStringStartsWith(Authenticator::COOKIE . '=', $response->getHeaderLine('Set-Cookie'));
        self::assertStringContainsString('HttpOnly', $response->getHeaderLine('Set-Cookie'));
        self::assertStringContainsString('Secure', $response->getHeaderLine('Set-Cookie'));
    }

    #[Test]
    public function a_wrong_password_redirects_back_with_an_error_and_no_cookie(): void {
        $response = new Login($this->authenticator)->submit($this->post(['email' => 'jana@example.test', 'password' => 'nope', 'next' => '/settings/assistants']));

        self::assertSame(303, $response->getStatusCode());
        self::assertSame('/login?error=invalid&next=%2Fsettings%2Fassistants', $response->getHeaderLine('Location'));
        self::assertSame('', $response->getHeaderLine('Set-Cookie'));
    }

    #[Test]
    public function too_many_failures_are_reported_as_throttled(): void {
        $controller = new Login($this->authenticator);
        for ($i = 0; $i < Authenticator::MAX_FAILURES_PER_EMAIL; $i++) {
            $controller->submit($this->post(['email' => 'jana@example.test', 'password' => 'nope']));
        }

        $response = $controller->submit($this->post(['email' => 'jana@example.test', 'password' => 'correct horse battery']));

        self::assertStringStartsWith('/login?error=throttled', $response->getHeaderLine('Location'));
        self::assertSame('', $response->getHeaderLine('Set-Cookie'));
    }

    #[Test]
    public function a_form_post_works_like_a_json_post(): void {
        $request = new ServerRequest('POST', 'https://app.test/login', ['Content-Type' => 'application/x-www-form-urlencoded'], http_build_query(['email' => 'jana@example.test', 'password' => 'correct horse battery']));

        self::assertSame('/', new Login($this->authenticator)->submit($request)->getHeaderLine('Location'));
    }

    /** @return iterable<string, array{?string, string}> */
    public static function redirectTargets(): iterable {
        yield 'local path' => ['/settings/assistants', '/settings/assistants'];
        yield 'with query' => ['/oauth/authorize?a=b&c=d', '/oauth/authorize?a=b&c=d'];
        yield 'another site' => ['https://evil.example/', '/'];
        yield 'protocol relative' => ['//evil.example/', '/'];
        yield 'backslash' => ['/\\evil.example', '/'];
        yield 'header injection' => ["/ok\r\nSet-Cookie: x=1", '/'];
        yield 'relative' => ['settings', '/'];
        yield 'empty' => ['', '/'];
        yield 'missing' => [null, '/'];
    }

    #[Test]
    #[DataProvider('redirectTargets')]
    public function only_local_paths_are_redirect_targets(?string $target, string $expected): void {
        self::assertSame($expected, SafeRedirect::local($target));
    }

    #[Test]
    public function a_sign_in_cannot_redirect_to_another_site(): void {
        $response = new Login($this->authenticator)->submit($this->post(['email' => 'jana@example.test', 'password' => 'correct horse battery', 'next' => 'https://evil.example/']));

        self::assertSame('/', $response->getHeaderLine('Location'));
    }

    #[Test]
    public function logout_deletes_the_session_and_expires_the_cookie(): void {
        $token = (string) $this->authenticator->attempt('jana@example.test', 'correct horse battery', '203.0.113.5')->token;
        $request = new ServerRequest('POST', 'https://app.test/logout')->withCookieParams([Authenticator::COOKIE => $token]);

        $response = new Logout($this->authenticator)->submit($request);

        self::assertSame('/login', $response->getHeaderLine('Location'));
        self::assertStringContainsString('Max-Age=0', $response->getHeaderLine('Set-Cookie'));
        self::assertNull($this->authenticator->userFromRequest($request));
    }

    #[Test]
    public function a_guest_is_sent_to_the_sign_in_with_the_page_to_return_to(): void {
        $response = new RequireLogin($this->authenticator)->process(new ServerRequest('GET', 'https://app.test/oauth/authorize?client_id=1'), $this->handler());

        self::assertSame(302, $response->getStatusCode());
        self::assertSame('/login?next=' . rawurlencode('/oauth/authorize?client_id=1'), $response->getHeaderLine('Location'));
    }

    #[Test]
    public function a_guest_visit_by_the_inertia_client_is_a_full_page_redirect(): void {
        $request = new ServerRequest('GET', 'https://app.test/settings/assistants', ['X-Inertia' => 'true']);

        $response = new RequireLogin($this->authenticator)->process($request, $this->handler());

        self::assertSame(409, $response->getStatusCode());
        self::assertSame('/login?next=%2Fsettings%2Fassistants', $response->getHeaderLine('X-Inertia-Location'));
    }

    #[Test]
    public function a_signed_in_person_passes_and_the_handler_sees_them(): void {
        $token = (string) $this->authenticator->attempt('jana@example.test', 'correct horse battery', '203.0.113.5')->token;
        $request = new ServerRequest('GET', 'https://app.test/settings/assistants')->withCookieParams([Authenticator::COOKIE => $token]);

        $seen = null;
        $response = new RequireLogin($this->authenticator)->process($request, $this->handler($seen));

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('jana@example.test', $seen?->email);
    }

    private function handler(mixed &$seen = null): RequestHandlerInterface {
        return new readonly class ($seen) implements RequestHandlerInterface {
            public function __construct(private mixed &$seen) {
            }

            public function handle(ServerRequestInterface $request): ResponseInterface {
                $this->seen = $request->getAttribute(RequireLogin::USER_ATTRIBUTE);

                return new Response();
            }
        };
    }
}
