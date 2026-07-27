<?php

declare(strict_types=1);

/**
 * Purpose: Runs the explicit middleware pipeline and local route dispatcher.
 * Responsibilities:
 * - Apply middleware in registration order.
 * - Convert every throwable into the redacted API error envelope.
 * Boundaries:
 * - Must not contain endpoint, persistence, or fiscal business logic.
 */

namespace DichiaroDaMe\Kernel\Http;

use DichiaroDaMe\Kernel\Error\ErrorResponder;
use DichiaroDaMe\Kernel\Routing\Router;
use Throwable;

final class Application
{
    /** @var Router */
    private $router;
    /** @var list<Middleware> */
    private $middleware;
    /** @var ErrorResponder */
    private $errors;

    /**
     * @param list<Middleware> $middleware
     */
    public function __construct(Router $router, array $middleware, ErrorResponder $errors)
    {
        $this->router = $router;
        $this->middleware = $middleware;
        $this->errors = $errors;
    }

    public function handle(Request $request): Response
    {
        $next = function (Request $current): Response {
            return $this->router->dispatch($current);
        };
        foreach (array_reverse($this->middleware) as $middleware) {
            $following = $next;
            $next = function (Request $current) use ($middleware, $following): Response {
                return $middleware->process($current, $following);
            };
        }
        try {
            return $next($request);
        } catch (Throwable $error) {
            return $this->errors->respond($error);
        }
    }
}
