<?php

declare(strict_types=1);

/**
 * Purpose: Applies non-cacheable, local-safe headers to every API response.
 * Boundaries:
 * - Must not add cookies, permissive CORS, or cache validators.
 */

namespace DichiaroDaMe\Kernel\Middleware;

use DichiaroDaMe\Kernel\Http\Middleware;
use DichiaroDaMe\Kernel\Http\Request;
use DichiaroDaMe\Kernel\Http\Response;

final class ResponseSecurityMiddleware implements Middleware
{
    public function process(Request $request, callable $next): Response
    {
        return $next($request)
            ->withHeader('Cache-Control', 'no-store, private')
            ->withHeader('Pragma', 'no-cache')
            ->withHeader(
                'Content-Security-Policy',
                "default-src 'none'; frame-ancestors 'none'; base-uri 'none'; form-action 'none'"
            )
            ->withHeader('X-Content-Type-Options', 'nosniff')
            ->withHeader('Referrer-Policy', 'no-referrer')
            ->withHeader('X-Frame-Options', 'DENY')
            ->withHeader('Cross-Origin-Resource-Policy', 'same-origin')
            ->withHeader('Cross-Origin-Opener-Policy', 'same-origin')
            ->withHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');
    }
}
