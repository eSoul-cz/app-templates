<?php

declare(strict_types=1);

namespace App\Http\Support;

use Psr\Http\Message\ServerRequestInterface;

/**
 * The address of the client for throttling. It is `REMOTE_ADDR` and nothing else: `X-Forwarded-For` is a header anyone can
 * send. Behind a proxy or load balancer the web server must be set up to put the real client there (trusted proxies), or
 * every visitor shares one address.
 */
final class ClientAddress
{
    public static function of(ServerRequestInterface $request): string {
        $address = $request->getServerParams()['REMOTE_ADDR'] ?? null;

        return is_string($address) && $address !== '' ? $address : 'unknown';
    }
}
