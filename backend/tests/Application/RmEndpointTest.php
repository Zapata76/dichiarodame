<?php

declare(strict_types=1);

/**
 * Purpose: Verifies the stateless RM endpoint, deterministic response, and safe errors.
 * Boundaries:
 * - Invokes the in-memory application with synthetic data and no DB or network.
 */

namespace DichiaroDaMe\Tests\Application;

use DichiaroDaMe\Kernel\Http\Application;
use DichiaroDaMe\Kernel\Http\Request;
use DichiaroDaMe\Tests\Support\RmRequestFixture;
use PHPUnit\Framework\TestCase;

final class RmEndpointTest extends TestCase
{
    public function testGoldenCalculationIsStatelessAndTraceable(): void
    {
        $interest = RmRequestFixture::income(
            'http-interest',
            'interest',
            '2025-02-10',
            '10',
            'EUR',
            null
        );
        $request = RmRequestFixture::request(
            [$interest],
            [RmRequestFixture::classification(
                $interest['fingerprint'],
                'foreign_account_interest'
            )],
            [RmRequestFixture::link($interest['fingerprint'], [])]
        );

        $first = $this->post($request);
        $second = $this->post($request);

        self::assertSame($first->body(), $second->body());
        self::assertSame('no-store, private', $first->headers()['Cache-Control']);
        self::assertArrayNotHasKey('Set-Cookie', $first->headers());
        $payload = $this->payload($first->body());
        self::assertSame('complete', $payload['status']);
        self::assertSame('it-2025-pf2026.0.3.0', $payload['ruleSetVersion']);
        self::assertIsArray($payload['formMapping']);
        self::assertSame(
            'redditi-pf-2026.rm.1.0.0',
            $payload['formMapping']['mappingVersion']
        );
        self::assertIsString($payload['calculationSemanticHash']);
        self::assertIsString($payload['semanticHash']);
    }

    public function testInvalidInputIsTypedAndNeverEchoed(): void
    {
        $marker = 'SYNTHETIC_RM_IDENTITY_MARKER';
        $response = $this->application()->handle(new Request(
            'POST',
            '/api/v1/tax/rm/calculate',
            $this->headers(),
            '{"caseId":"' . $marker . '"}'
        ));

        self::assertSame(422, $response->status());
        self::assertStringContainsString('INVALID_RM_INPUT', $response->body());
        self::assertStringNotContainsString($marker, $response->body());
        self::assertStringNotContainsString('trace', strtolower($response->body()));
    }

    /** @param array<string,mixed> $data */
    private function post(array $data): \DichiaroDaMe\Kernel\Http\Response
    {
        $body = json_encode($data);
        self::assertIsString($body);
        $response = $this->application()->handle(new Request(
            'POST',
            '/api/v1/tax/rm/calculate',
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

    /** @return array<string,mixed> */
    private function payload(string $body): array
    {
        $payload = json_decode($body, true);
        self::assertIsArray($payload);
        /** @var array<string,mixed> $payload */
        return $payload;
    }
}
