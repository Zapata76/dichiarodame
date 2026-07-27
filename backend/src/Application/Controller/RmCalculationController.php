<?php

declare(strict_types=1);

/**
 * Purpose: Exposes the stateless deterministic Quadro RM calculation endpoint.
 * Boundaries:
 * - Thin controller with no tax rules, mapping, SQL, filesystem, session, or logging.
 */

namespace DichiaroDaMe\Application\Controller;

use DichiaroDaMe\Application\Dto\RmCalculationRequest;
use DichiaroDaMe\Application\Service\RmCalculationService;
use DichiaroDaMe\Kernel\Http\Request;
use DichiaroDaMe\Kernel\Http\Response;

final class RmCalculationController
{
    /** @var RmCalculationService */
    private $service;

    public function __construct(RmCalculationService $service)
    {
        $this->service = $service;
    }

    public function __invoke(Request $request): Response
    {
        return Response::json(
            $this->service->run(RmCalculationRequest::fromJson($request->body()))
        );
    }
}
