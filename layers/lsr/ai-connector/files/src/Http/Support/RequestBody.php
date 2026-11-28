<?php

declare(strict_types=1);

namespace App\Http\Support;

use Nyholm\Psr7\ServerRequest;
use Psr\Http\Message\ServerRequestInterface;

/** Reads the fields of a form or JSON body and hands libraries a plain PSR-7 request (they read `getParsedBody()` and `getQueryParams()`). */
final class RequestBody
{
    /** @return array<array-key, mixed> */
    public static function fields(ServerRequestInterface $request): array {
        $type = strtolower($request->getHeaderLine('Content-Type'));
        $parsed = $request->getParsedBody();
        if (is_array($parsed) && $parsed !== []) {
            return $parsed;
        }
        $raw = (string) $request->getBody();
        if ($request->getBody()->isSeekable()) {
            $request->getBody()->rewind();
        }
        if ($raw === '') {
            return [];
        }
        if (str_contains($type, 'json')) {
            $decoded = json_decode($raw, true);

            return is_array($decoded) ? $decoded : [];
        }
        parse_str($raw, $fields);

        return $fields;
    }

    public static function plain(ServerRequestInterface $request): ServerRequestInterface {
        return new ServerRequest(
            $request->getMethod(),
            $request->getUri(),
            $request->getHeaders(),
            (string) $request->getBody(),
            $request->getProtocolVersion(),
            $request->getServerParams(),
        )
            ->withQueryParams($request->getQueryParams())
            ->withCookieParams($request->getCookieParams())
            ->withParsedBody(self::fields($request));
    }

    public static function isSecure(ServerRequestInterface $request): bool {
        return $request->getUri()->getScheme() === 'https';
    }
}
