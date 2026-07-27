<?php

declare(strict_types=1);

/**
 * Purpose: Enforces the loopback Host, Origin, and configured-bind boundary.
 * Responsibilities:
 * - Reject public listeners, invalid Host values, and cross-origin web requests.
 * - Permit only explicit local development origins.
 * Boundaries:
 * - Must run before request body parsing or application services.
 */

namespace DichiaroDaMe\Kernel\Middleware;

use DichiaroDaMe\Kernel\Error\ApiError;
use DichiaroDaMe\Kernel\Http\Middleware;
use DichiaroDaMe\Kernel\Http\Request;
use DichiaroDaMe\Kernel\Http\Response;

final class LocalBoundaryMiddleware implements Middleware
{
    /** @var string */
    private $configuredBind;
    /** @var list<string> */
    private $allowedOrigins;

    /**
     * @param list<string> $allowedOrigins
     */
    public function __construct(string $configuredBind, array $allowedOrigins)
    {
        $this->configuredBind = strtolower($configuredBind);
        $this->allowedOrigins = array_map('strtolower', $allowedOrigins);
    }

    public function process(Request $request, callable $next): Response
    {
        if (!$this->isLoopbackHost($this->configuredBind)) {
            throw new ApiError(
                'RUNTIME_NOT_LOCAL',
                'Il runtime Community deve essere avviato sul loopback.',
                503
            );
        }
        $host = $request->header('host');
        if ($host === null || !$this->isLoopbackAuthority(strtolower($host))) {
            throw new ApiError('HOST_NOT_ALLOWED', 'Host locale non consentito.', 403);
        }
        $origin = $request->header('origin');
        if ($origin !== null && !in_array(strtolower($origin), $this->allowedOrigins, true)) {
            throw new ApiError('ORIGIN_NOT_ALLOWED', 'Origine browser non consentita.', 403);
        }
        return $next($request);
    }

    private function isLoopbackAuthority(string $authority): bool
    {
        if (preg_match('/^(localhost|127\.0\.0\.1|\[::1\])(?::(\d{1,5}))?$/', $authority, $matches) !== 1) {
            return false;
        }
        return !isset($matches[2]) || (int) $matches[2] <= 65535;
    }

    private function isLoopbackHost(string $host): bool
    {
        return in_array($host, ['localhost', '127.0.0.1', '::1', '[::1]'], true);
    }
}
