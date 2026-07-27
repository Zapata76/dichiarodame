<?php

declare(strict_types=1);

/**
 * Purpose: Dispatches exact local API routes without reflection or magic.
 * Responsibilities:
 * - Match an explicit HTTP method and path.
 * - Delegate to a callable controller and reject unknown routes.
 * Boundaries:
 * - Must not perform dependency lookup, SQL, or domain calculations.
 */

namespace DichiaroDaMe\Kernel\Routing;

use DichiaroDaMe\Kernel\Error\ApiError;
use DichiaroDaMe\Kernel\Http\Request;
use DichiaroDaMe\Kernel\Http\Response;

final class Router
{
    /** @var list<array{method:string,path:string,handler:callable(Request):Response}> */
    private $routes = [];

    /**
     * @param callable(Request):Response $handler
     */
    public function add(string $method, string $path, callable $handler): void
    {
        $this->routes[] = [
            'method' => strtoupper($method),
            'path' => $path,
            'handler' => $handler,
        ];
    }

    public function dispatch(Request $request): Response
    {
        foreach ($this->routes as $route) {
            if ($route['method'] === $request->method() && $route['path'] === $request->path()) {
                return $route['handler']($request);
            }
        }
        throw new ApiError('ROUTE_NOT_FOUND', 'Endpoint locale non trovato.', 404);
    }
}
