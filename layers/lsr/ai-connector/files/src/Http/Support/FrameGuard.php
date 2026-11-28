<?php

declare(strict_types=1);

namespace App\Http\Support;

use Psr\Http\Message\ResponseInterface;

/** Forbids framing of a page that asks for a decision or a password, so another site cannot overlay it (clickjacking). */
final class FrameGuard
{
    public static function apply(ResponseInterface $response): ResponseInterface {
        return $response
            ->withHeader('X-Frame-Options', 'DENY')
            ->withHeader('Content-Security-Policy', "frame-ancestors 'none'");
    }
}
