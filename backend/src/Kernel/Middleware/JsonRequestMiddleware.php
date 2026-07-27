<?php

declare(strict_types=1);

/**
 * Purpose: Requires non-simple JSON requests for mutative local API methods.
 * Responsibilities:
 * - Reject multipart/form data and missing application request headers.
 * Boundaries:
 * - Does not decode, log, persist, or inspect JSON payload content.
 */

namespace DichiaroDaMe\Kernel\Middleware;

use DichiaroDaMe\Kernel\Error\ApiError;
use DichiaroDaMe\Kernel\Http\Middleware;
use DichiaroDaMe\Kernel\Http\Request;
use DichiaroDaMe\Kernel\Http\Response;

final class JsonRequestMiddleware implements Middleware
{
    public function process(Request $request, callable $next): Response
    {
        if (in_array($request->method(), ['GET', 'HEAD', 'OPTIONS'], true)) {
            return $next($request);
        }
        $contentType = strtolower((string) $request->header('content-type'));
        if (strpos($contentType, 'application/json') !== 0) {
            throw new ApiError('JSON_REQUIRED', 'Le API locali accettano solo JSON.', 415);
        }
        if ($request->header('x-dichiaro-request') !== 'local-browser') {
            throw new ApiError(
                'LOCAL_REQUEST_HEADER_REQUIRED',
                'Header applicativo locale mancante.',
                403
            );
        }
        return $next($request);
    }
}
