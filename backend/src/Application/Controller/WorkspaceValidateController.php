<?php

declare(strict_types=1);

/**
 * Purpose: Exposes strict stateless canonical workspace validation.
 * Boundaries:
 * - Thin controller with no SQL, filesystem, session, or domain algorithm.
 */

namespace DichiaroDaMe\Application\Controller;

use DichiaroDaMe\Application\Dto\CanonicalWorkspaceRequest;
use DichiaroDaMe\Application\Service\WorkspaceValidationService;
use DichiaroDaMe\Kernel\Http\Request;
use DichiaroDaMe\Kernel\Http\Response;

final class WorkspaceValidateController
{
    /** @var WorkspaceValidationService */
    private $service;

    public function __construct(WorkspaceValidationService $service)
    {
        $this->service = $service;
    }

    public function __invoke(Request $request): Response
    {
        return Response::json(
            $this->service->validate(CanonicalWorkspaceRequest::fromJson($request->body()))
        );
    }
}
