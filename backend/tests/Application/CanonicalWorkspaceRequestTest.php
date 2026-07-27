<?php

declare(strict_types=1);

/**
 * Purpose: Verifies strict JSON DTO validation and explicit strategy/balance contracts.
 * Boundaries:
 * - Uses synthetic arrays and performs no HTTP, database, or filesystem operation.
 */

namespace DichiaroDaMe\Tests\Application;

use DichiaroDaMe\Application\Dto\CanonicalWorkspaceRequest;
use DichiaroDaMe\Kernel\Error\ApiError;
use DichiaroDaMe\Tests\Support\CanonicalRequestFixture;
use PHPUnit\Framework\TestCase;

final class CanonicalWorkspaceRequestTest extends TestCase
{
    public function testValidCompleteRequestNormalizesEverySection(): void
    {
        $data = CanonicalRequestFixture::request([
            CanonicalRequestFixture::event(
                'buy-1',
                'trade',
                '2025-01-10',
                '2',
                '-20',
                'EUR',
                'instrument.synthetic.one',
                ['side' => 'buy']
            ),
        ]);
        $request = CanonicalWorkspaceRequest::fromJson((string) json_encode($data));

        self::assertCount(1, $request->events());
        self::assertSame('0', $request->quantityTolerance());
        self::assertSame('oldest_first', $request->lotStrategy()->order());
        self::assertSame(8, $request->lotStrategy()->costScale());
    }

    /**
     * @dataProvider invalidRequestProvider
     * @param callable(array<string,mixed>):array<string,mixed> $change
     */
    public function testInvalidRequestsReturnTypedSafeErrors(callable $change): void
    {
        $data = $change(CanonicalRequestFixture::request());
        try {
            CanonicalWorkspaceRequest::fromJson((string) json_encode($data));
            self::fail('Invalid request was accepted.');
        } catch (ApiError $error) {
            self::assertSame('INVALID_CANONICAL_INPUT', $error->errorCode());
            $encoded = json_encode($data);
            self::assertIsString($encoded);
            self::assertStringNotContainsString($encoded, $error->getMessage());
        }
    }

    /**
     * @return iterable<string,array{callable(array<string,mixed>):array<string,mixed>}>
     */
    public function invalidRequestProvider(): iterable
    {
        yield 'extra root key' => [static function (array $data): array {
            $data['identity'] = 'forbidden';
            return $data;
        }];
        yield 'numeric tolerance' => [static function (array $data): array {
            $data['tolerances']['cash'] = 1;
            return $data;
        }];
        yield 'implicit strategy' => [static function (array $data): array {
            $data['lotStrategy']['order'] = 'automatic';
            return $data;
        }];
        yield 'duplicate cash scope' => [static function (array $data): array {
            $row = ['scopeId' => 'scope.default', 'currency' => 'EUR', 'amount' => '1'];
            $data['openingCash'] = [$row, $row];
            return $data;
        }];
    }

    public function testMalformedJsonUsesSeparateErrorCode(): void
    {
        try {
            CanonicalWorkspaceRequest::fromJson('{');
            self::fail('Malformed JSON was accepted.');
        } catch (ApiError $error) {
            self::assertSame('INVALID_JSON', $error->errorCode());
            self::assertSame(400, $error->httpStatus());
        }
    }
}
