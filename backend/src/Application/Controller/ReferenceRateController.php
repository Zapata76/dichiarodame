<?php

declare(strict_types=1);

/**
 * Purpose: Exposes stateless attributed exchange-rate resolution.
 * Boundaries:
 * - Thin controller with no SQL, filesystem, clock, session, or calculation rule.
 */

namespace DichiaroDaMe\Application\Controller;

use DichiaroDaMe\Application\Dto\ReferenceRateRequest;
use DichiaroDaMe\Application\Service\ReferenceRateResolutionService;
use DichiaroDaMe\Domain\Error\DomainError;
use DichiaroDaMe\Kernel\Error\ApiError;
use DichiaroDaMe\Kernel\Http\Request;
use DichiaroDaMe\Kernel\Http\Response;

final class ReferenceRateController
{
    /** @var ReferenceRateResolutionService */
    private $service;

    public function __construct(ReferenceRateResolutionService $service)
    {
        $this->service = $service;
    }

    public function __invoke(Request $request): Response
    {
        try {
            return Response::json(
                $this->service->resolve(ReferenceRateRequest::fromJson($request->body()))
            );
        } catch (DomainError $error) {
            throw new ApiError(
                'RULE_SET_UNAVAILABLE',
                'Il rule set richiesto non è disponibile per gli anni indicati.',
                422
            );
        }
    }
}
