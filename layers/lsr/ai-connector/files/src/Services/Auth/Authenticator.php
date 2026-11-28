<?php

declare(strict_types=1);

namespace App\Services\Auth;

use Psr\Clock\ClockInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Sign-in with an e-mail and a password, and the login session behind the `app_session` cookie.
 *
 * The session is a random token in an HttpOnly cookie and a hash of it in the database. Every sign-in issues a new token
 * (no session fixation), a sign-out deletes it on the server. Failed attempts are throttled per pair of e-mail address and
 * client address, and per client address alone. So whoever guesses a password is stopped, while a stranger who types
 * someone's e-mail address wrong a few times only blocks their own address, never the account for its owner. The cost:
 * guessing from many addresses at once against one account is not stopped by the throttle (the Argon2id hashing cost and
 * the password length are what limit it there).
 */
final class Authenticator
{
    public const string COOKIE = 'app_session';
    public const int SESSION_DAYS = 14;
    public const int MAX_FAILURES_PER_EMAIL_AND_IP = 5;
    public const int MAX_FAILURES_PER_IP = 20;
    public const int WINDOW_SECONDS = 900;

    /** Verified for an unknown e-mail address so the response time does not tell whether the account exists. */
    private ?string $dummyHash = null;

    public function __construct(
        private readonly UserRepository $users,
        private readonly PasswordHasher $hasher,
        private readonly LoginSessionStore $sessions,
        private readonly LoginThrottle $throttle,
        private readonly ClockInterface $clock,
    ) {
    }

    public function attempt(string $email, string $password, string $ip): LoginResult {
        $email = mb_strtolower(trim($email));
        $now = $this->clock->now();
        $since = $now->modify('-' . self::WINDOW_SECONDS . ' seconds');
        $pairKey = self::key('email+ip', $email . '|' . $ip);
        $ipKey = self::key('ip', $ip);

        if (
            $this->throttle->failures($pairKey, $since) >= self::MAX_FAILURES_PER_EMAIL_AND_IP
            || $this->throttle->failures($ipKey, $since) >= self::MAX_FAILURES_PER_IP
        ) {
            return LoginResult::throttled();
        }

        $credentials = $email === '' ? null : $this->users->findCredentialsByEmail($email);
        $hash = $credentials->passwordHash ?? ($this->dummyHash ??= $this->hasher->hash(bin2hex(random_bytes(8))));
        $valid = $this->hasher->verify($password, $hash) && $credentials !== null;

        if ( ! $valid) {
            $this->throttle->recordFailure($pairKey, $now);
            $this->throttle->recordFailure($ipKey, $now);

            return LoginResult::invalid();
        }

        $this->throttle->clear($pairKey);
        $token = bin2hex(random_bytes(32));
        $this->sessions->create($credentials->user->id, self::hashToken($token), $now->modify('+' . self::SESSION_DAYS . ' days'));

        return LoginResult::success($token, $credentials->user);
    }

    public function userFromRequest(ServerRequestInterface $request): ?User {
        $token = $request->getCookieParams()[self::COOKIE] ?? null;
        if ( ! is_string($token) || $token === '') {
            return null;
        }
        $userId = $this->sessions->findUserId(self::hashToken($token), $this->clock->now());

        return $userId === null ? null : $this->users->findById($userId);
    }

    public function logout(ServerRequestInterface $request): void {
        $token = $request->getCookieParams()[self::COOKIE] ?? null;
        if (is_string($token) && $token !== '') {
            $this->sessions->revoke(self::hashToken($token));
        }
    }

    /** The `Set-Cookie` value that stores a login session token. */
    public static function cookie(string $token, bool $secure): string {
        return self::cookieHeader($token, self::SESSION_DAYS * 86400, $secure);
    }

    /** The `Set-Cookie` value that removes the cookie. */
    public static function expiredCookie(bool $secure): string {
        return self::cookieHeader('', 0, $secure);
    }

    private static function cookieHeader(string $value, int $maxAge, bool $secure): string {
        return self::COOKIE . '=' . $value . '; Path=/; Max-Age=' . $maxAge . '; HttpOnly; SameSite=Lax' . ($secure ? '; Secure' : '');
    }

    private static function hashToken(string $token): string {
        return hash('sha256', $token);
    }

    private static function key(string $kind, string $value): string {
        return hash('sha256', $kind . '|' . $value);
    }
}
