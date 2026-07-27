<?php

declare(strict_types=1);

/**
 * Purpose: Exposes the stateless deterministic Quadro RT calculation endpoint.
 * Boundaries:
 * - Thin controller with no tax rules, mapping, SQL, filesystem, session, or logging.
 */

namespace DichiaroDaMe\Application\Controller;

use DichiaroDaMe\Application\Dto\RtCalculationRequest;
use DichiaroDaMe\Application\Service\RtCalculationService;
use DichiaroDaMe\Kernel\Http\Request;
use DichiaroDaMe\Kernel\Http\Response;

final class RtCalculationController
{
    /** @var RtCalculationService */
    private $service;

    public function __construct(RtCalculationService $service)
    {
        $this->service = $service;
    }

    public function __invoke(Request $request): Response
    {
        return Response::json(
            $this->service->run(RtCalculationRequest::fromJson($request->body()))
        );
    }
}
