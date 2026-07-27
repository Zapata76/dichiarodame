<?php

declare(strict_types=1);

/**
 * Purpose: Defines one explicit HTTP middleware step for the minimal kernel.
 * Boundaries:
 * - Implementations must remain stateless and must not inspect fiscal payloads.
 */

namespace DichiaroDaMe\Kernel\Http;

interface Middleware
{
    /**
     * @param callable(Request):Response $next
     */
    public function process(Request $request, callable $next): Response;
}
