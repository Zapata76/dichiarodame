<?php

declare(strict_types=1);

/**
 * Purpose: Verifies the stateless RW endpoint, deterministic output, and safe errors.
 * Boundaries:
 * - Invokes the in-memory application with synthetic evidence and no DB or network.
 */

namespace DichiaroDaMe\Tests\Application;

use DichiaroDaMe\Kernel\Http\Application;
use DichiaroDaMe\Kernel\Http\Request;
use DichiaroDaMe\Tests\Support\RwRequestFixture;
use PHPUnit\Framework\TestCase;

final class RwEndpointTest extends TestCase
{
    public function testGoldenCalculationIsStatelessAndTraceable(): void
    {
        $request = RwRequestFixture::request([
            RwRequestFixture::holding(
                'http',
                'listed_equity',
                '2025-01-01',
                '2025-12-31',
                '1000',
                '1200'
            ),
        ], [], RwRequestFixture::selection('scenario.rw.analytical'));

        $first = $this->post($request);
        $second = $this->post($request);

        self::assertSame($first->body(), $second->body());
        self::assertSame('no-store, private', $first->headers()['Cache-Control']);
        self::assertArrayNotHasKey('Set-Cookie', $first->headers());
        $payload = json_decode($first->body(), true);
        self::assertIsArray($payload);
        self::assertSame('complete', $payload['status']);
        self::assertSame('it-2025-pf2026.0.4.0', $payload['ruleSetVersion']);
        self::assertSame('redditi-pf-2026.rw.1.0.0', $payload['formMapping']['mappingVersion']);
    }

    public function testInvalidInputIsTypedAndRedacted(): void
    {
        $marker = 'SYNTHETIC_RW_IDENTITY_MARKER';
        $response = $this->application()->handle(new Request(
            'POST',
            '/api/v1/tax/rw/calculate',
            $this->headers(),
            '{"caseId":"' . $marker . '"}'
        ));

        self::assertSame(422, $response->status());
        self::assertStringContainsString('INVALID_RW_INPUT', $response->body());
        self::assertStringNotContainsString($marker, $response->body());
    }

    /** @param array<string,mixed> $data */
    private function post(array $data): \DichiaroDaMe\Kernel\Http\Response
    {
        $body = json_encode($data);
        self::assertIsString($body);
        $response = $this->application()->handle(new Request(
            'POST',
            '/api/v1/tax/rw/calculate',
            $this->headers(),
            $body
        ));
        self::assertSame(200, $response->status());
        return $response;
    }

    private function application(): Application
    {
        /** @var Application $application */
        $application = require dirname(__DIR__, 2) . '/bootstrap.php';
        return $application;
    }

    /** @return array<string,string> */
    private function headers(): array
    {
        return [
            'Host' => '127.0.0.1:8188',
            'Content-Type' => 'application/json',
            'X-Dichiaro-Request' => 'local-browser',
        ];
    }
}
