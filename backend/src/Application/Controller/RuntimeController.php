<?php

declare(strict_types=1);

/**
 * Purpose: Describes non-sensitive Community Local runtime capabilities.
 * Boundaries:
 * - Must not disclose environment paths, credentials, identity, or case state.
 */

namespace DichiaroDaMe\Application\Controller;

use DichiaroDaMe\Kernel\Http\Request;
use DichiaroDaMe\Kernel\Http\Response;
use DichiaroDaMe\Support\BuildInfo;

final class RuntimeController
{
    public function __invoke(Request $request): Response
    {
        return Response::json([
            'edition' => BuildInfo::EDITION,
            'version' => BuildInfo::VERSION,
            'phpVersion' => PHP_VERSION,
            'localOnly' => true,
            'authentication' => false,
            'persistence' => 'reference-data-only',
        ]);
    }
}
