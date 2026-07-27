<?php

declare(strict_types=1);

/**
 * Purpose: Verifies normalized request metadata and immutable JSON responses.
 * Boundaries:
 * - Uses synthetic HTTP values and no server globals, sessions, or cookies.
 */

namespace DichiaroDaMe\Tests\Kernel\Http;

use DichiaroDaMe\Kernel\Http\Request;
use DichiaroDaMe\Kernel\Http\Response;
use PHPUnit\Framework\TestCase;

final class RequestResponseTest extends TestCase
{
    public function testRequestNormalizesMethodHeadersAndDeclaredLength(): void
    {
        $request = new Request('post', '/api/test', [
            'HOST' => ' 127.0.0.1:8188 ',
            'Content-Length' => '42',
        ], '{}');

        self::assertSame('POST', $request->method());
        self::assertSame('/api/test', $request->path());
        self::assertSame('127.0.0.1:8188', $request->header('host'));
        self::assertSame(42, $request->contentLength());
        self::assertSame('{}', $request->body());
    }

    public function testRequestUsesBodyLengthWhenHeaderIsInvalid(): void
    {
        $request = new Request('GET', '', ['Content-Length' => 'not-a-number'], 'abc');

        self::assertSame('/', $request->path());
        self::assertSame(3, $request->contentLength());
        self::assertNull($request->header('missing'));
    }

    public function testJsonResponseIsImmutableAndHasNoCookie(): void
    {
        $response = Response::json(['status' => 'ok']);
        $secured = $response->withHeader('Cache-Control', 'no-store, private');

        self::assertSame(200, $response->status());
        self::assertArrayNotHasKey('Cache-Control', $response->headers());
        self::assertSame('no-store, private', $secured->headers()['Cache-Control']);
        self::assertArrayNotHasKey('Set-Cookie', $secured->headers());
        self::assertSame('{"status":"ok"}', $secured->body());
    }

    public function testRequestFactoryKeepsQueryAndSuperglobalsOutsidePath(): void
    {
        $previous = $_SERVER;
        $_SERVER = [
            'REQUEST_METHOD' => 'GET',
            'REQUEST_URI' => '/api/v1/health?synthetic=ignored',
            'HTTP_HOST' => '127.0.0.1:8188',
            'HTTP_X_SYNTHETIC' => 'technical',
            'CONTENT_TYPE' => 'application/json',
            'NON_HEADER' => 'ignored',
            'NON_STRING' => [],
        ];
        try {
            $request = Request::fromGlobals();
        } finally {
            $_SERVER = $previous;
        }

        self::assertSame('/api/v1/health', $request->path());
        self::assertSame('technical', $request->header('x-synthetic'));
        self::assertSame('application/json', $request->header('content-type'));
        self::assertNull($request->header('non-header'));
    }
}
