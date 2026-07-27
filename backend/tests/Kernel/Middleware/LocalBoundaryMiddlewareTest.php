<?php

declare(strict_types=1);

/**
 * Purpose: Exercises allowed and rejected localhost Host/Origin combinations.
 * Boundaries:
 * - Uses synthetic headers and never opens a network listener.
 */

namespace DichiaroDaMe\Tests\Kernel\Middleware;

use DichiaroDaMe\Kernel\Error\ApiError;
use DichiaroDaMe\Kernel\Http\Request;
use DichiaroDaMe\Kernel\Http\Response;
use DichiaroDaMe\Kernel\Middleware\LocalBoundaryMiddleware;
use PHPUnit\Framework\TestCase;

final class LocalBoundaryMiddlewareTest extends TestCase
{
    /** @var callable(Request):Response */
    private $next;

    protected function setUp(): void
    {
        $this->next = static function (Request $request): Response {
            return Response::json(['status' => 'ok']);
        };
    }

    /**
     * @dataProvider allowedAuthorityProvider
     */
    public function testAllowsLoopbackHostsAndKnownOrigins(string $host, ?string $origin): void
    {
        $middleware = $this->middleware('127.0.0.1');
        $headers = ['Host' => $host];
        if ($origin !== null) {
            $headers['Origin'] = $origin;
        }
        $response = $middleware->process(new Request('GET', '/', $headers), $this->next);

        self::assertSame(200, $response->status());
    }

    /**
     * @return iterable<string,array{string,?string}>
     */
    public function allowedAuthorityProvider(): iterable
    {
        yield 'IPv4 with port' => ['127.0.0.1:8188', 'http://127.0.0.1:4200'];
        yield 'localhost without origin' => ['localhost', null];
        yield 'IPv6' => ['[::1]:8188', 'http://localhost:4200'];
    }

    /**
     * @dataProvider rejectedRequestProvider
     */
    public function testRejectsPublicHostOrOrigin(
        string $bind,
        string $host,
        ?string $origin,
        string $expectedCode
    ): void {
        $headers = ['Host' => $host];
        if ($origin !== null) {
            $headers['Origin'] = $origin;
        }

        try {
            $this->middleware($bind)->process(new Request('GET', '/', $headers), $this->next);
            self::fail('Expected local boundary rejection.');
        } catch (ApiError $error) {
            self::assertSame($expectedCode, $error->errorCode());
        }
    }

    /**
     * @return iterable<string,array{string,string,?string,string}>
     */
    public function rejectedRequestProvider(): iterable
    {
        yield 'public bind' => ['0.0.0.0', '127.0.0.1', null, 'RUNTIME_NOT_LOCAL'];
        yield 'public host' => ['127.0.0.1', 'example.invalid', null, 'HOST_NOT_ALLOWED'];
        $userinfoHost = 'localhost' . '@' . 'example.invalid';
        yield 'userinfo host' => ['127.0.0.1', $userinfoHost, null, 'HOST_NOT_ALLOWED'];
        yield 'DNS rebinding suffix' => [
            '127.0.0.1',
            '127.0.0.1.example.invalid',
            null,
            'HOST_NOT_ALLOWED',
        ];
        yield 'decimal IPv4 alias' => ['127.0.0.1', '2130706433', null, 'HOST_NOT_ALLOWED'];
        yield 'short IPv4 alias' => ['127.0.0.1', '127.1', null, 'HOST_NOT_ALLOWED'];
        yield 'loopback trailing dot' => ['127.0.0.1', 'localhost.', null, 'HOST_NOT_ALLOWED'];
        $encodedLoopback = '%31%32%37' . '.0.0.1';
        yield 'encoded loopback' => ['127.0.0.1', $encodedLoopback, null, 'HOST_NOT_ALLOWED'];
        yield 'cross origin' => [
            '127.0.0.1',
            '127.0.0.1:8188',
            'https://example.invalid',
            'ORIGIN_NOT_ALLOWED',
        ];
        yield 'DNS rebinding origin suffix' => [
            '127.0.0.1',
            '127.0.0.1:8188',
            'http://127.0.0.1:4200.example.invalid',
            'ORIGIN_NOT_ALLOWED',
        ];
        yield 'opaque null origin' => [
            '127.0.0.1',
            '127.0.0.1:8188',
            'null',
            'ORIGIN_NOT_ALLOWED',
        ];
        $confusedOrigin = 'http://localhost:4200' . '@' . 'example.invalid';
        yield 'origin userinfo confusion' => [
            '127.0.0.1',
            '127.0.0.1:8188',
            $confusedOrigin,
            'ORIGIN_NOT_ALLOWED',
        ];
        yield 'origin trailing slash' => [
            '127.0.0.1',
            '127.0.0.1:8188',
            'http://127.0.0.1:4200/',
            'ORIGIN_NOT_ALLOWED',
        ];
        yield 'invalid port' => ['127.0.0.1', 'localhost:99999', null, 'HOST_NOT_ALLOWED'];
    }

    private function middleware(string $bind): LocalBoundaryMiddleware
    {
        return new LocalBoundaryMiddleware($bind, [
            'http://127.0.0.1:4200',
            'http://localhost:4200',
        ]);
    }
}
