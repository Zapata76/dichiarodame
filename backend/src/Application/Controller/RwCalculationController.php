<?php

declare(strict_types=1);

/**
 * Purpose: Exposes the stateless deterministic Quadro RW calculation endpoint.
 * Boundaries:
 * - Thin controller with no tax, form, broker, persistence, or session logic.
 */

namespace DichiaroDaMe\Application\Controller;

use DichiaroDaMe\Application\Dto\RwCalculationRequest;
use DichiaroDaMe\Application\Service\RwCalculationService;
use DichiaroDaMe\Kernel\Http\Request;
use DichiaroDaMe\Kernel\Http\Response;

final class RwCalculationController
{
    /** @var RwCalculationService */ private $service;

    public function __construct(RwCalculationService $service)
    {
        $this->service = $service;
    }

    public function __invoke(Request $request): Response
    {
        return Response::json(
            $this->service->run(RwCalculationRequest::fromJson($request->body()))
        );
    }
}
