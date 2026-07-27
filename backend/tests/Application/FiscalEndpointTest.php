<?php

declare(strict_types=1);

/**
 * Purpose: Verifies stateless fiscal routes, safe errors, headers, and marker non-persistence.
 * Boundaries:
 * - Invokes the in-memory application without sockets, DB, sessions, or external files.
 */

namespace DichiaroDaMe\Tests\Application;

use DichiaroDaMe\Kernel\Http\Application;
use DichiaroDaMe\Kernel\Http\Request;
use DichiaroDaMe\Tests\Support\CanonicalRequestFixture;
use PHPUnit\Framework\TestCase;

final class FiscalEndpointTest extends TestCase
{
    /**
     * @dataProvider endpointProvider
     */
    public function testFiscalEndpointsAreJsonNoStoreAndDeterministic(string $path): void
    {
        $application = $this->application();
        $body = json_encode(CanonicalRequestFixture::request());
        self::assertIsString($body);
        $request = new Request('POST', $path, $this->headers(), $body);

        $first = $application->handle($request);
        $second = $application->handle($request);

        self::assertSame(200, $first->status());
        self::assertSame($first->body(), $second->body());
        self::assertSame('no-store, private', $first->headers()['Cache-Control']);
        self::assertArrayNotHasKey('Set-Cookie', $first->headers());
    }

    /**
     * @return iterable<string,array{string}>
     */
    public function endpointProvider(): iterable
    {
        yield 'validation' => ['/api/v1/workspace/validate'];
        yield 'reconciliation' => ['/api/v1/reconciliation/run'];
        yield 'lots' => ['/api/v1/lots/build'];
    }

    public function testInvalidPayloadIsTypedAndNeverEchoed(): void
    {
        $marker = 'SYNTHETIC_FISCAL_MARKER_NOT_FOR_LOGS';
        $response = $this->application()->handle(new Request(
            'POST',
            '/api/v1/reconciliation/run',
            $this->headers(),
            '{"marker":"' . $marker . '"}'
        ));

        self::assertSame(422, $response->status());
        self::assertStringContainsString('INVALID_CANONICAL_INPUT', $response->body());
        self::assertStringNotContainsString($marker, $response->body());
        self::assertStringNotContainsString('trace', strtolower($response->body()));
    }

    public function testE2eQuantityAndCashEquationsCloseThroughHttpBoundary(): void
    {
        $instrument = 'instrument.synthetic.e2e';
        $data = CanonicalRequestFixture::request([
            CanonicalRequestFixture::event(
                'e2e-buy',
                'trade',
                '2025-01-10',
                '2',
                '-20',
                'EUR',
                $instrument,
                ['side' => 'buy']
            ),
        ]);
        $data['openingQuantities'] = [[
            'scopeId' => 'scope.default',
            'instrumentId' => $instrument,
            'quantity' => '0',
        ]];
        $data['closingQuantities'] = [[
            'scopeId' => 'scope.default',
            'instrumentId' => $instrument,
            'quantity' => '2',
        ]];
        $data['openingCash'] = [[
            'scopeId' => 'scope.default',
            'currency' => 'EUR',
            'amount' => '20',
        ]];
        $data['closingCash'] = [[
            'scopeId' => 'scope.default',
            'currency' => 'EUR',
            'amount' => '0',
        ]];

        $payload = $this->post('/api/v1/reconciliation/run', $data);
        self::assertSame('complete', $payload['status']);
        $quantity = $payload['quantity'];
        $cash = $payload['cash'];
        self::assertIsArray($quantity);
        self::assertIsArray($cash);
        self::assertIsArray($quantity[0]);
        self::assertIsArray($cash[0]);
        self::assertSame('0', $quantity[0]['difference']);
        self::assertSame('0', $cash[0]['difference']);
    }

    public function testE2eMissingHistoricalCostBlocksThroughHttpBoundary(): void
    {
        $data = CanonicalRequestFixture::request([
            CanonicalRequestFixture::event(
                'e2e-sell',
                'trade',
                '2025-02-10',
                '-2',
                '30',
                'EUR',
                'instrument.synthetic.e2e',
                ['side' => 'sell']
            ),
        ]);

        $payload = $this->post('/api/v1/lots/build', $data);
        self::assertSame('blocked', $payload['status']);
        $blockers = $payload['blockers'];
        self::assertIsArray($blockers);
        self::assertIsArray($blockers[0]);
        self::assertSame('HISTORICAL_COST_MISSING', $blockers[0]['code']);
    }

    private function application(): Application
    {
        /** @var Application $application */
        $application = require dirname(__DIR__, 2) . '/bootstrap.php';
        return $application;
    }

    /**
     * @param array<string,mixed> $data
     * @return array<string,mixed>
     */
    private function post(string $path, array $data): array
    {
        $body = json_encode($data);
        self::assertIsString($body);
        $response = $this->application()->handle(
            new Request('POST', $path, $this->headers(), $body)
        );
        self::assertSame(200, $response->status());
        $payload = json_decode($response->body(), true);
        self::assertIsArray($payload);
        /** @var array<string,mixed> $payload */
        return $payload;
    }

    /**
     * @return array<string,string>
     */
    private function headers(): array
    {
        return [
            'Host' => '127.0.0.1:8188',
            'Content-Type' => 'application/json',
            'X-Dichiaro-Request' => 'local-browser',
        ];
    }
}
