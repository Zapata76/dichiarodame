<?php

declare(strict_types=1);

/**
 * Purpose: Exposes stateless deterministic lot and transfer construction.
 * Boundaries:
 * - Thin controller with no SQL, filesystem, session, or tax-form logic.
 */

namespace DichiaroDaMe\Application\Controller;

use DichiaroDaMe\Application\Dto\CanonicalWorkspaceRequest;
use DichiaroDaMe\Application\Service\LotsBuildService;
use DichiaroDaMe\Kernel\Http\Request;
use DichiaroDaMe\Kernel\Http\Response;

final class LotsBuildController
{
    /** @var LotsBuildService */
    private $service;

    public function __construct(LotsBuildService $service)
    {
        $this->service = $service;
    }

    public function __invoke(Request $request): Response
    {
        return Response::json(
            $this->service->run(CanonicalWorkspaceRequest::fromJson($request->body()))
        );
    }
}
