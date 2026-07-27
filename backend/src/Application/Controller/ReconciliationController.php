<?php

declare(strict_types=1);

/**
 * Purpose: Exposes stateless deterministic reconciliation for canonical facts.
 * Boundaries:
 * - Thin controller with no SQL, filesystem, session, or calculation logic.
 */

namespace DichiaroDaMe\Application\Controller;

use DichiaroDaMe\Application\Dto\CanonicalWorkspaceRequest;
use DichiaroDaMe\Application\Service\ReconciliationService;
use DichiaroDaMe\Kernel\Http\Request;
use DichiaroDaMe\Kernel\Http\Response;

final class ReconciliationController
{
    /** @var ReconciliationService */
    private $service;

    public function __construct(ReconciliationService $service)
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
