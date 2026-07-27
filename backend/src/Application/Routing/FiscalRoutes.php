<?php

declare(strict_types=1);

/**
 * Purpose: Composes stateless fiscal services and registers their exact local routes.
 * Boundaries:
 * - Uses no container, service locator, database, filesystem, or hidden global state.
 */

namespace DichiaroDaMe\Application\Routing;

use DichiaroDaMe\Application\Controller\LotsBuildController;
use DichiaroDaMe\Application\Controller\ReconciliationController;
use DichiaroDaMe\Application\Controller\WorkspaceValidateController;
use DichiaroDaMe\Application\Service\LotsBuildService;
use DichiaroDaMe\Application\Service\ReconciliationService;
use DichiaroDaMe\Application\Service\WorkspaceValidationService;
use DichiaroDaMe\Domain\Service\AcquisitionLotFactory;
use DichiaroDaMe\Domain\Service\AdjustmentApplier;
use DichiaroDaMe\Domain\Service\CashReconciler;
use DichiaroDaMe\Domain\Service\IncomeWithholdingReconciler;
use DichiaroDaMe\Domain\Service\LotAllocationService;
use DichiaroDaMe\Domain\Service\LotBuilder;
use DichiaroDaMe\Domain\Service\QuantityReconciler;
use DichiaroDaMe\Domain\Service\TransferMatcher;
use DichiaroDaMe\Kernel\Routing\Router;

final class FiscalRoutes
{
    public static function register(Router $router): void
    {
        $adjustments = new AdjustmentApplier();
        $validation = new WorkspaceValidationService();
        $reconciliation = new ReconciliationService(
            $validation,
            new QuantityReconciler($adjustments),
            new CashReconciler($adjustments),
            new IncomeWithholdingReconciler()
        );
        $lots = new LotsBuildService(
            $validation,
            new LotBuilder(
                new AcquisitionLotFactory($adjustments),
                new LotAllocationService($adjustments),
                new TransferMatcher()
            )
        );
        $router->add(
            'POST',
            '/api/v1/workspace/validate',
            new WorkspaceValidateController($validation)
        );
        $router->add(
            'POST',
            '/api/v1/reconciliation/run',
            new ReconciliationController($reconciliation)
        );
        $router->add('POST', '/api/v1/lots/build', new LotsBuildController($lots));
    }

    private function __construct()
    {
    }
}
