<?php

declare(strict_types=1);

/**
 * Purpose: Rejects oversized requests before JSON parsing or application work.
 * Boundaries:
 * - Uses declared/raw byte size only and never logs body content.
 */

namespace DichiaroDaMe\Kernel\Middleware;

use DichiaroDaMe\Kernel\Error\ApiError;
use DichiaroDaMe\Kernel\Http\Middleware;
use DichiaroDaMe\Kernel\Http\Request;
use DichiaroDaMe\Kernel\Http\Response;

final class RequestSizeMiddleware implements Middleware
{
    /** @var int */
    private $maximumBytes;

    public function __construct(int $maximumBytes)
    {
        $this->maximumBytes = $maximumBytes;
    }

    public function process(Request $request, callable $next): Response
    {
        if ($request->contentLength() > $this->maximumBytes) {
            throw new ApiError('PAYLOAD_TOO_LARGE', 'Richiesta locale troppo grande.', 413);
        }
        return $next($request);
    }
}
