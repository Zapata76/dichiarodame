<?php

declare(strict_types=1);

/**
 * Purpose: Verifies diagnostic routes, middleware ordering, and redacted errors.
 * Boundaries:
 * - Exercises the kernel in memory without sockets, sessions, database, or user data.
 */

namespace DichiaroDaMe\Tests\Kernel\Http;

use DichiaroDaMe\Application\Controller\HealthController;
use DichiaroDaMe\Application\Controller\RuntimeController;
use DichiaroDaMe\Kernel\Error\ErrorResponder;
use DichiaroDaMe\Kernel\Http\Application;
use DichiaroDaMe\Kernel\Http\Request;
use DichiaroDaMe\Kernel\Http\Response;
use DichiaroDaMe\Kernel\Middleware\JsonRequestMiddleware;
use DichiaroDaMe\Kernel\Middleware\LocalBoundaryMiddleware;
use DichiaroDaMe\Kernel\Middleware\RedactedRequestLogger;
use DichiaroDaMe\Kernel\Middleware\RequestSizeMiddleware;
use DichiaroDaMe\Kernel\Middleware\ResponseSecurityMiddleware;
use DichiaroDaMe\Kernel\Routing\Router;
use PHPUnit\Framework\TestCase;

final class ApplicationTest extends TestCase
{
    public function testHealthAndRuntimeRoutesArePublicWithoutLogin(): void
    {
        $application = $this->application($logs);
        $health = $application->handle($this->request('GET', '/api/v1/health'));
        $runtime = $application->handle($this->request('GET', '/api/v1/runtime'));

        self::assertSame(200, $health->status());
        self::assertStringContainsString('"status":"ok"', $health->body());
        self::assertStringContainsString('"edition":"community-local"', $runtime->body());
        self::assertStringContainsString('"authentication":false', $runtime->body());
        self::assertSame('no-store, private', $health->headers()['Cache-Control']);
        self::assertSame(
            "default-src 'none'; frame-ancestors 'none'; base-uri 'none'; form-action 'none'",
            $health->headers()['Content-Security-Policy']
        );
        self::assertSame('DENY', $health->headers()['X-Frame-Options']);
        self::assertSame('nosniff', $health->headers()['X-Content-Type-Options']);
        self::assertSame('no-referrer', $health->headers()['Referrer-Policy']);
        self::assertSame('same-origin', $health->headers()['Cross-Origin-Resource-Policy']);
        self::assertSame('same-origin', $health->headers()['Cross-Origin-Opener-Policy']);
        self::assertArrayNotHasKey('Access-Control-Allow-Origin', $health->headers());
        self::assertArrayNotHasKey('Set-Cookie', $health->headers());
        self::assertCount(2, $logs);
    }

    public function testUnknownRouteUsesRedactedNoStoreErrorEnvelope(): void
    {
        $application = $this->application($logs);
        $response = $application->handle($this->request('GET', '/missing'));
        $decoded = json_decode($response->body(), true);

        self::assertIsArray($decoded);
        self::assertIsArray($decoded['error']);
        self::assertSame(404, $response->status());
        self::assertSame('ROUTE_NOT_FOUND', $decoded['error']['code']);
        self::assertArrayHasKey('requestId', $decoded['error']);
        self::assertSame('no-store, private', $response->headers()['Cache-Control']);
        self::assertStringNotContainsString('trace', strtolower($response->body()));
    }

    public function testHostAndRequestSizeFailuresAreBlocking(): void
    {
        $application = $this->application($logs);
        $badHost = new Request('GET', '/api/v1/health', ['Host' => 'example.invalid']);
        $large = new Request('POST', '/api/v1/health', [
            'Host' => '127.0.0.1:8188',
            'Content-Length' => '1001',
        ]);

        self::assertSame(403, $application->handle($badHost)->status());
        self::assertSame(413, $application->handle($large)->status());
    }

    public function testMutativeRequestsRequireJsonAndApplicationHeader(): void
    {
        $application = $this->application($logs);
        $form = new Request('POST', '/missing', [
            'Host' => '127.0.0.1:8188',
            'Content-Type' => 'multipart/form-data',
        ]);
        $withoutHeader = new Request('POST', '/missing', [
            'Host' => '127.0.0.1:8188',
            'Content-Type' => 'application/json',
        ], '{}');
        $validBoundary = new Request('POST', '/missing', [
            'Host' => '127.0.0.1:8188',
            'Content-Type' => 'application/json',
            'X-Dichiaro-Request' => 'local-browser',
        ], '{}');

        self::assertSame(415, $application->handle($form)->status());
        self::assertSame(403, $application->handle($withoutHeader)->status());
        self::assertSame(404, $application->handle($validBoundary)->status());
    }

    public function testLoggerDoesNotIncludeRequestBodyOrHeaders(): void
    {
        $application = $this->application($logs);
        $marker = 'SYNTHETIC_PRIVATE_MARKER';
        $request = new Request('GET', '/api/v1/health', [
            'Host' => '127.0.0.1:8188',
            'X-Synthetic' => $marker,
        ], $marker);
        $application->handle($request);

        self::assertCount(1, $logs);
        self::assertStringNotContainsString($marker, $logs[0]);
        self::assertStringContainsString('path=/api/v1/health', $logs[0]);
    }

    /**
     * @param list<string> $logs
     */
    private function application(?array &$logs): Application
    {
        $logs = [];
        $router = new Router();
        $router->add('GET', '/api/v1/health', new HealthController());
        $router->add('GET', '/api/v1/runtime', new RuntimeController());
        $logger = new RedactedRequestLogger(static function (string $entry) use (&$logs): void {
            $logs[] = $entry;
        });
        return new Application($router, [
            new LocalBoundaryMiddleware('127.0.0.1', ['http://127.0.0.1:4200']),
            new RequestSizeMiddleware(1000),
            new JsonRequestMiddleware(),
            $logger,
            new ResponseSecurityMiddleware(),
        ], new ErrorResponder());
    }

    private function request(string $method, string $path): Request
    {
        return new Request($method, $path, ['Host' => '127.0.0.1:8188']);
    }
}
