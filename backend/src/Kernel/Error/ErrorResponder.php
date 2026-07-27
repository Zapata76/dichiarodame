<?php

declare(strict_types=1);

/**
 * Purpose: Converts failures into a stable redacted JSON error envelope.
 * Responsibilities:
 * - Preserve expected API error codes and hide unexpected exception details.
 * - Add a random request identifier unrelated to payload content.
 * Boundaries:
 * - Must not serialize stack traces, exception context, or request data.
 */

namespace DichiaroDaMe\Kernel\Error;

use DichiaroDaMe\Kernel\Http\Response;
use Throwable;

final class ErrorResponder
{
    public function respond(Throwable $error): Response
    {
        $expected = $error instanceof ApiError;
        $status = $expected ? $error->httpStatus() : 500;
        $code = $expected ? $error->errorCode() : 'INTERNAL_ERROR';
        $message = $expected
            ? $error->getMessage()
            : 'Errore interno del runtime locale.';

        return Response::json([
            'error' => [
                'code' => $code,
                'message' => $message,
                'requestId' => bin2hex(random_bytes(8)),
            ],
        ], $status)
            ->withHeader('Cache-Control', 'no-store, private')
            ->withHeader('Pragma', 'no-cache')
            ->withHeader('X-Content-Type-Options', 'nosniff')
            ->withHeader('Referrer-Policy', 'no-referrer')
            ->withHeader('X-Frame-Options', 'DENY')
            ->withHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');
    }
}
