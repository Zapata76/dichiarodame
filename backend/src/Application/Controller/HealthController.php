<?php

declare(strict_types=1);

/**
 * Purpose: Returns a small deterministic liveness response for the local runtime.
 * Boundaries:
 * - Must not query fiscal state, sessions, documents, or external services.
 */

namespace DichiaroDaMe\Application\Controller;

use DichiaroDaMe\Kernel\Http\Request;
use DichiaroDaMe\Kernel\Http\Response;

final class HealthController
{
    public function __invoke(Request $request): Response
    {
        return Response::json([
            'status' => 'ok',
            'service' => 'dichiarodame-local-api',
        ]);
    }
}
