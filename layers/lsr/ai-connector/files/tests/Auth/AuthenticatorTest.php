<?php

declare(strict_types=1);

namespace Tests\Auth;

use App\Services\Auth\Authenticator;
use App\Services\Auth\LoginStatus;
use App\Services\Auth\PasswordHasher;
use Nyholm\Psr7\ServerRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Tests\Support\AiConnector\FixedClock;
use Tests\Support\AiConnector\InMemoryLoginSessions;
use Tests\Support\AiConnector\InMemoryLoginThrottle;
use Tests\Support\AiConnector\InMemoryUsers;

#[CoversClass(Authenticator::class)]
#[CoversClass(PasswordHasher::class)]
final class AuthenticatorTest extends TestCase
{
    private const string PASSWORD = 'correct horse battery staple';

    private InMemoryUsers $users;
    private InMemoryLoginSessions $sessions;
    private FixedClock $clock;
    private Authenticator $authenticator;

    protected function setUp(): void {
        $hasher = new PasswordHasher();
        $this->users = new InMemoryUsers();
        $this->users->create('Jana@Example.test', 'Jana', $hasher->hash(self::PASSWORD));
        $this->sessions = new InMemoryLoginSessions();
        $this->clock = new FixedClock();
        $this->authenticator = new Authenticator($this->users, $hasher, $this->sessions, new InMemoryLoginThrottle(), $this->clock);
    }

    #[Test]
    public function passwords_are_hashed_with_argon2id(): void {
        $hash = $this->users->hashOf('jana@example.test');

        self::assertNotNull($hash);
        self::assertStringStartsWith('$argon2id$', $hash);
        self::assertStringNotContainsString(self::PASSWORD, $hash);
    }

    #[Test]
    public function the_right_password_signs_in_and_the_cookie_identifies_the_person(): void {
        $result = $this->authenticator->attempt(' JANA@example.test ', self::PASSWORD, '203.0.113.5');

        self::assertSame(LoginStatus::Success, $result->status);
        self::assertNotNull($result->token);
        self::assertCount(1, $this->sessions->sessions);
        self::assertArrayNotHasKey($result->token, $this->sessions->sessions, 'only a hash of the token is stored');

        $request = new ServerRequest('GET', '/')->withCookieParams([Authenticator::COOKIE => $result->token]);
        self::assertSame('jana@example.test', $this->authenticator->userFromRequest($request)?->email);
    }

    #[Test]
    public function a_wrong_password_or_an_unknown_e_mail_is_the_same_failure(): void {
        self::assertSame(LoginStatus::InvalidCredentials, $this->authenticator->attempt('jana@example.test', 'wrong', '203.0.113.5')->status);
        self::assertSame(LoginStatus::InvalidCredentials, $this->authenticator->attempt('nobody@example.test', self::PASSWORD, '203.0.113.5')->status);
        self::assertSame(LoginStatus::InvalidCredentials, $this->authenticator->attempt('', '', '203.0.113.5')->status);
        self::assertSame([], $this->sessions->sessions);
    }

    #[Test]
    public function every_sign_in_issues_a_new_token(): void {
        $first = $this->authenticator->attempt('jana@example.test', self::PASSWORD, '203.0.113.5');
        $second = $this->authenticator->attempt('jana@example.test', self::PASSWORD, '203.0.113.5');

        self::assertNotSame($first->token, $second->token);
    }

    #[Test]
    public function repeated_failures_throttle_that_address_for_the_account_but_not_the_owner_elsewhere(): void {
        for ($i = 0; $i < Authenticator::MAX_FAILURES_PER_EMAIL_AND_IP; $i++) {
            $this->authenticator->attempt('jana@example.test', 'wrong', '203.0.113.5');
        }

        self::assertSame(LoginStatus::Throttled, $this->authenticator->attempt('jana@example.test', self::PASSWORD, '203.0.113.5')->status);
        self::assertSame(LoginStatus::Success, $this->authenticator->attempt('jana@example.test', self::PASSWORD, '198.51.100.1')->status);

        $this->clock->advance('+' . (Authenticator::WINDOW_SECONDS + 1) . ' seconds');
        self::assertSame(LoginStatus::Success, $this->authenticator->attempt('jana@example.test', self::PASSWORD, '203.0.113.5')->status);
    }

    #[Test]
    public function one_address_guessing_many_accounts_is_throttled(): void {
        for ($i = 0; $i < Authenticator::MAX_FAILURES_PER_IP; $i++) {
            $this->authenticator->attempt('user' . $i . '@example.test', 'wrong', '203.0.113.9');
        }

        self::assertSame(LoginStatus::Throttled, $this->authenticator->attempt('jana@example.test', self::PASSWORD, '203.0.113.9')->status);
        self::assertSame(LoginStatus::Success, $this->authenticator->attempt('jana@example.test', self::PASSWORD, '198.51.100.7')->status);
    }

    #[Test]
    public function a_session_expires_and_a_logout_deletes_it_on_the_server(): void {
        $token = (string) $this->authenticator->attempt('jana@example.test', self::PASSWORD, '203.0.113.5')->token;
        $request = new ServerRequest('GET', '/')->withCookieParams([Authenticator::COOKIE => $token]);

        $this->authenticator->logout($request);
        self::assertNull($this->authenticator->userFromRequest($request));

        $token = (string) $this->authenticator->attempt('jana@example.test', self::PASSWORD, '203.0.113.5')->token;
        $request = new ServerRequest('GET', '/')->withCookieParams([Authenticator::COOKIE => $token]);
        $this->clock->advance('+' . (Authenticator::SESSION_DAYS + 1) . ' days');
        self::assertNull($this->authenticator->userFromRequest($request));
    }

    #[Test]
    public function an_unknown_or_missing_cookie_is_not_a_person(): void {
        self::assertNull($this->authenticator->userFromRequest(new ServerRequest('GET', '/')));
        self::assertNull($this->authenticator->userFromRequest(new ServerRequest('GET', '/')->withCookieParams([Authenticator::COOKIE => 'guess'])));
    }

    #[Test]
    public function the_cookie_is_http_only_same_site_and_secure_over_https(): void {
        $cookie = Authenticator::cookie('abc', true);

        self::assertStringContainsString('HttpOnly', $cookie);
        self::assertStringContainsString('SameSite=Lax', $cookie);
        self::assertStringContainsString('Secure', $cookie);
        self::assertStringNotContainsString('Secure', Authenticator::cookie('abc', false));
        self::assertStringContainsString('Max-Age=0', Authenticator::expiredCookie(true));
    }
}
