<?php

declare(strict_types=1);

/**
 * Purpose: Verifies stateless rule-set and exchange-rate endpoints end to end.
 * Boundaries:
 * - Uses bundled public reference data with no DB, external network, or fiscal persistence.
 */

namespace DichiaroDaMe\Tests\Application;

use DichiaroDaMe\Kernel\Http\Application;
use DichiaroDaMe\Kernel\Http\Request;
use PHPUnit\Framework\TestCase;

final class ReferenceEndpointTest extends TestCase
{
    public function testRuleSetCatalogIsExplicitAndFormMappingIsSeparate(): void
    {
        $response = $this->application()->handle(new Request(
            'GET',
            '/api/v1/reference/rule-sets',
            ['Host' => '127.0.0.1:8188']
        ));
        $payload = $this->payload($response->body());

        self::assertSame(200, $response->status());
        self::assertSame('no-store, private', $response->headers()['Cache-Control']);
        self::assertArrayNotHasKey('Set-Cookie', $response->headers());
        self::assertIsArray($payload['ruleSets']);
        self::assertIsArray($payload['formCatalogs']);
        /** @var list<array<string,mixed>> $ruleSets */
        $ruleSets = $payload['ruleSets'];
        /** @var list<array<string,mixed>> $formCatalogs */
        $formCatalogs = $payload['formCatalogs'];
        self::assertSame('2025', $ruleSets[0]['taxYear']);
        self::assertSame('validated', $ruleSets[0]['status']);
        self::assertSame('RedditiPf2026', $formCatalogs[0]['model']);
        self::assertSame(
            'unavailable_until_official_sources',
            $payload['futureRuleSets']
        );
    }

    public function testExactFallbackAndManualSnapshotsAreDeterministic(): void
    {
        $request = $this->request([[
            'requestId' => 'rate.exact',
            'date' => '2025-01-02',
            'baseCurrency' => 'EUR',
            'quoteCurrency' => 'USD',
            'manualAdjustment' => null,
        ], [
            'requestId' => 'rate.fallback',
            'date' => '2025-01-04',
            'baseCurrency' => 'EUR',
            'quoteCurrency' => 'USD',
            'manualAdjustment' => null,
        ], [
            'requestId' => 'rate.manual',
            'date' => '2025-01-04',
            'baseCurrency' => 'EUR',
            'quoteCurrency' => 'CHF',
            'manualAdjustment' => [
                'rate' => '0.94',
                'reason' => 'Explicit synthetic test adjustment.',
            ],
        ]]);

        $first = $this->post($request);
        $second = $this->post($request);

        self::assertSame($first->body(), $second->body());
        $payload = $this->payload($first->body());
        self::assertSame('complete', $payload['status']);
        self::assertIsArray($payload['results']);
        /** @var list<array<string,mixed>> $results */
        $results = $payload['results'];
        self::assertIsArray($results[0]['snapshot']);
        self::assertIsArray($results[1]['snapshot']);
        self::assertIsArray($results[2]['snapshot']);
        /** @var array<string,mixed> $exact */
        $exact = $results[0]['snapshot'];
        /** @var array<string,mixed> $fallback */
        $fallback = $results[1]['snapshot'];
        /** @var array<string,mixed> $manual */
        $manual = $results[2]['snapshot'];
        self::assertSame('1.0321', $exact['rate']);
        self::assertSame(
            '2025-01-03',
            $fallback['effectiveDate']
        );
        self::assertTrue($fallback['fallbackApplied']);
        self::assertSame(
            'manual-adjustment',
            $manual['sourceId']
        );
    }

    public function testUnavailableRateBlocksOnlyItsResolution(): void
    {
        $response = $this->post($this->request([[
            'requestId' => 'rate.missing',
            'date' => '2025-12-31',
            'baseCurrency' => 'EUR',
            'quoteCurrency' => 'CHF',
            'manualAdjustment' => null,
        ]]));
        $payload = $this->payload($response->body());

        self::assertSame(200, $response->status());
        self::assertSame('blocked', $payload['status']);
        self::assertIsArray($payload['results']);
        /** @var list<array<string,mixed>> $results */
        $results = $payload['results'];
        self::assertIsArray($results[0]['finding']);
        /** @var array<string,mixed> $finding */
        $finding = $results[0]['finding'];
        self::assertSame(
            'REFERENCE_RATE_NOT_AVAILABLE',
            $finding['code']
        );
        self::assertNull($results[0]['snapshot']);
    }

    public function testFutureRuleSetAndIdentityFieldsFailClosedWithoutEcho(): void
    {
        $future = $this->request([[
            'requestId' => 'rate.future',
            'date' => '2026-01-02',
            'baseCurrency' => 'EUR',
            'quoteCurrency' => 'USD',
            'manualAdjustment' => null,
        ]]);
        $future['taxYear'] = '2026';
        $future['formYear'] = '2027';
        $future['ruleSetVersion'] = 'current';
        $futureResponse = $this->post($future);
        self::assertSame(422, $futureResponse->status());
        self::assertStringContainsString('RULE_SET_UNAVAILABLE', $futureResponse->body());

        $invalid = $this->request([[
            'requestId' => 'rate.invalid',
            'date' => '2025-01-02',
            'baseCurrency' => 'EUR',
            'quoteCurrency' => 'USD',
            'manualAdjustment' => null,
        ]]);
        $invalid['userId'] = 'SYNTHETIC_IDENTITY_MARKER';
        $invalidResponse = $this->post($invalid);
        self::assertSame(422, $invalidResponse->status());
        self::assertStringContainsString(
            'INVALID_REFERENCE_RATE_INPUT',
            $invalidResponse->body()
        );
        self::assertStringNotContainsString(
            'SYNTHETIC_IDENTITY_MARKER',
            $invalidResponse->body()
        );
    }

    /**
     * @param list<array<string,mixed>> $requests
     * @return array<string,mixed>
     */
    private function request(array $requests): array
    {
        return [
            'schemaVersion' => '1.0.0',
            'taxYear' => '2025',
            'formYear' => '2026',
            'ruleSetVersion' => 'it-2025-pf2026.0.1.0',
            'requests' => $requests,
        ];
    }

    /** @param array<string,mixed> $data */
    private function post(array $data): \DichiaroDaMe\Kernel\Http\Response
    {
        return $this->application()->handle(new Request(
            'POST',
            '/api/v1/reference/exchange-rates/resolve',
            [
                'Host' => '127.0.0.1:8188',
                'Content-Type' => 'application/json',
                'X-Dichiaro-Request' => 'local-browser',
            ],
            (string) json_encode($data)
        ));
    }

    private function application(): Application
    {
        /** @var Application $application */
        $application = require dirname(__DIR__, 2) . '/bootstrap.php';
        return $application;
    }

    /** @return array<string,mixed> */
    private function payload(string $body): array
    {
        $payload = json_decode($body, true);
        self::assertIsArray($payload);
        /** @var array<string,mixed> $payload */
        return $payload;
    }
}
