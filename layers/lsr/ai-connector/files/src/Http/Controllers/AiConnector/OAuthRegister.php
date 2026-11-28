<?php

declare(strict_types=1);

namespace App\Http\Controllers\AiConnector;

use App\Core\Controller;
use App\Http\Support\ClientAddress;
use App\Http\Support\RequestBody;
use App\Services\AiConnector\ClientRegistration;
use App\Services\AiConnector\RateLimiter;
use Lsr\Core\Requests\Response;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Dynamic client registration (RFC 7591), limited to the redirect domains of the assistants. The endpoint is open by
 * design, so it is limited per client address (`MAX_PER_MINUTE`).
 */
final class OAuthRegister extends Controller
{
    public const int MAX_PER_MINUTE = 10;

    public function __construct(
        private readonly ClientRegistration $registration,
        private readonly RateLimiter $limiter,
    ) {
    }

    public function register(ServerRequestInterface $request): ResponseInterface {
        if ($this->limiter->hit('register:' . ClientAddress::of($request)) > self::MAX_PER_MINUTE) {
            return Response::create(429, ['Cache-Control' => 'no-store', 'Retry-After' => (string) max(1, $this->limiter->retryAfter())])
                ->withJsonBody(['error' => 'rate_limited', 'error_description' => 'Too many registrations. Try again shortly.']);
        }
        $result = $this->registration->register(RequestBody::fields($request));

        return Response::create($result->status, ['Cache-Control' => 'no-store'])->withJsonBody($result->body);
    }
}
