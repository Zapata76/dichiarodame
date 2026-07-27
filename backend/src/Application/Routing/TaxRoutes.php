<?php

declare(strict_types=1);

/**
 * Purpose: Composes explicit annual tax services and registers their stateless routes.
 * Boundaries:
 * - Uses no repository, filesystem, session, service locator, or mutable global.
 */

namespace DichiaroDaMe\Application\Routing;

use DichiaroDaMe\Application\Controller\RmCalculationController;
use DichiaroDaMe\Application\Controller\RwCalculationController;
use DichiaroDaMe\Application\Controller\RtCalculationController;
use DichiaroDaMe\Application\Service\RmCalculationService;
use DichiaroDaMe\Application\Service\RwCalculationService;
use DichiaroDaMe\Application\Service\RtCalculationService;
use DichiaroDaMe\Forms\RedditiPf2026\RmFormMapper;
use DichiaroDaMe\Forms\RedditiPf2026\RwFormMapper;
use DichiaroDaMe\Forms\RedditiPf2026\RtFormMapper;
use DichiaroDaMe\Kernel\Routing\Router;
use DichiaroDaMe\Tax\Italy\Common\ExplicitRoundingService;
use DichiaroDaMe\Tax\Italy\Common\RuleSetRegistry;
use DichiaroDaMe\Tax\Italy\Y2025\RmCalculationEngine;
use DichiaroDaMe\Tax\Italy\Y2025\RwCalculationEngine;
use DichiaroDaMe\Tax\Italy\Y2025\RwDayCountConvention;
use DichiaroDaMe\Tax\Italy\Y2025\RwHoldingCalculator;
use DichiaroDaMe\Tax\Italy\Y2025\RwScenarioService;
use DichiaroDaMe\Tax\Italy\Y2025\RtCalculationEngine;
use DichiaroDaMe\Tax\Italy\Y2025\Y2025RmRuleSet;
use DichiaroDaMe\Tax\Italy\Y2025\Y2025RwRuleSet;
use DichiaroDaMe\Tax\Italy\Y2025\Y2025RtRuleSet;
use DichiaroDaMe\Tax\Italy\Y2025\Y2025RuleSet;

final class TaxRoutes
{
    public static function register(Router $router): void
    {
        $rounding = new ExplicitRoundingService();
        $registry = new RuleSetRegistry([
            Y2025RuleSet::manifest(),
            Y2025RtRuleSet::manifest(),
            Y2025RmRuleSet::manifest(),
            Y2025RwRuleSet::manifest(),
        ]);
        $rtService = new RtCalculationService(
            $registry,
            new RtCalculationEngine($rounding),
            new RtFormMapper($rounding)
        );
        $router->add(
            'POST',
            '/api/v1/tax/rt/calculate',
            new RtCalculationController($rtService)
        );
        $router->add(
            'POST',
            '/api/v1/tax/rm/calculate',
            new RmCalculationController(new RmCalculationService(
                $registry,
                new RmCalculationEngine($rounding),
                new RmFormMapper($rounding)
            ))
        );
        $days = new RwDayCountConvention();
        $router->add(
            'POST',
            '/api/v1/tax/rw/calculate',
            new RwCalculationController(new RwCalculationService(
                $registry,
                new RwCalculationEngine(
                    new RwHoldingCalculator($days, $rounding),
                    new RwScenarioService($days, $rounding)
                ),
                new RwFormMapper($rounding)
            ))
        );
    }

    private function __construct()
    {
    }
}
