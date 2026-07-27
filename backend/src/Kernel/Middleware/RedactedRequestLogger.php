<?php

declare(strict_types=1);

/**
 * Purpose: Logs minimal technical request metadata without sensitive content.
 * Responsibilities:
 * - Record method, route, status, integer duration, and random request ID.
 * Boundaries:
 * - Must not log headers, bodies, query strings, filenames, amounts, or identifiers.
 */

namespace DichiaroDaMe\Kernel\Middleware;

use DichiaroDaMe\Kernel\Http\Middleware;
use DichiaroDaMe\Kernel\Http\Request;
use DichiaroDaMe\Kernel\Http\Response;

final class RedactedRequestLogger implements Middleware
{
    /** @var callable(string):void */
    private $sink;

    /**
     * @param callable(string):void $sink
     */
    public function __construct(callable $sink)
    {
        $this->sink = $sink;
    }

    public function process(Request $request, callable $next): Response
    {
        $started = hrtime(true);
        $response = $next($request);
        $elapsed = intdiv(hrtime(true) - $started, 1000000);
        $entry = sprintf(
            'request_id=%s method=%s path=%s status=%d duration_ms=%d',
            bin2hex(random_bytes(8)),
            $request->method(),
            $request->path(),
            $response->status(),
            $elapsed
        );
        ($this->sink)($entry);
        return $response;
    }
}
