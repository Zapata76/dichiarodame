<?php

declare(strict_types=1);

/**
 * Purpose: Composes the explicit frameworkless Community Local HTTP application.
 * Responsibilities:
 * - Register local-only middleware and the public diagnostic routes.
 * Boundaries:
 * - Must not initialize sessions, cookies, fiscal storage, or service locators.
 */

use DichiaroDaMe\Application\Controller\HealthController;
use DichiaroDaMe\Application\Controller\RuntimeController;
use DichiaroDaMe\Application\Routing\FiscalRoutes;
use DichiaroDaMe\Application\Routing\ReferenceRoutes;
use DichiaroDaMe\Application\Routing\TaxRoutes;
use DichiaroDaMe\Kernel\Error\ErrorResponder;
use DichiaroDaMe\Kernel\Http\Application;
use DichiaroDaMe\Kernel\Middleware\JsonRequestMiddleware;
use DichiaroDaMe\Kernel\Middleware\LocalBoundaryMiddleware;
use DichiaroDaMe\Kernel\Middleware\RedactedRequestLogger;
use DichiaroDaMe\Kernel\Middleware\RequestSizeMiddleware;
use DichiaroDaMe\Kernel\Middleware\ResponseSecurityMiddleware;
use DichiaroDaMe\Kernel\Routing\Router;

$router = new Router();
$router->add('GET', '/api/v1/health', new HealthController());
$router->add('GET', '/api/v1/runtime', new RuntimeController());
FiscalRoutes::register($router);
ReferenceRoutes::register($router, dirname(__DIR__));
TaxRoutes::register($router);

$bind = getenv('DDM_BIND_HOST');
$configuredBind = is_string($bind) && $bind !== '' ? $bind : '127.0.0.1';
$origins = [
    'http://127.0.0.1:4200',
    'http://localhost:4200',
    'http://127.0.0.1:8188',
    'http://localhost:8188',
];
$logger = new RedactedRequestLogger(static function (string $entry): void {
    error_log($entry);
});

return new Application($router, [
    new LocalBoundaryMiddleware($configuredBind, $origins),
    new RequestSizeMiddleware(1048576),
    new JsonRequestMiddleware(),
    $logger,
    new ResponseSecurityMiddleware(),
], new ErrorResponder());
