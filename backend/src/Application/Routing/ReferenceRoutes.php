<?php

declare(strict_types=1);

/**
 * Purpose: Composes public reference-data and governed rule-set routes.
 * Boundaries:
 * - Uses only public repositories and explicit manifests; no case persistence or globals.
 */

namespace DichiaroDaMe\Application\Routing;

use DichiaroDaMe\Application\Controller\ReferenceRateController;
use DichiaroDaMe\Application\Controller\RuleSetController;
use DichiaroDaMe\Application\Service\ReferenceRateResolutionService;
use DichiaroDaMe\Infrastructure\ReferenceData\ReferenceRepositoryFactory;
use DichiaroDaMe\Kernel\Routing\Router;
use DichiaroDaMe\Tax\Italy\Common\RuleSetRegistry;
use DichiaroDaMe\Tax\Italy\Y2025\Y2025RmRuleSet;
use DichiaroDaMe\Tax\Italy\Y2025\Y2025RwRuleSet;
use DichiaroDaMe\Tax\Italy\Y2025\Y2025RtRuleSet;
use DichiaroDaMe\Tax\Italy\Y2025\Y2025RuleSet;

final class ReferenceRoutes
{
    public static function register(Router $router, string $projectRoot): void
    {
        $registry = new RuleSetRegistry([
            Y2025RuleSet::manifest(),
            Y2025RtRuleSet::manifest(),
            Y2025RmRuleSet::manifest(),
            Y2025RwRuleSet::manifest(),
        ]);
        $repository = (new ReferenceRepositoryFactory())->create(
            $projectRoot . '/shared/reference-data/bank-of-italy-2025-sample.json'
        );
        $router->add(
            'POST',
            '/api/v1/reference/exchange-rates/resolve',
            new ReferenceRateController(
                new ReferenceRateResolutionService($repository, $registry)
            )
        );
        $router->add(
            'GET',
            '/api/v1/reference/rule-sets',
            new RuleSetController($registry)
        );
    }

    private function __construct()
    {
    }
}
