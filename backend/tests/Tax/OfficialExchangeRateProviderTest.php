<?php

declare(strict_types=1);

/**
 * Purpose: Verifies exact, inverse, fallback, identity, manual, and unavailable rate paths.
 * Boundaries:
 * - Uses a small fictional in-memory repository and no network or database.
 */

namespace DichiaroDaMe\Tests\Tax;

use DichiaroDaMe\Domain\Error\InvalidDomainValue;
use DichiaroDaMe\Domain\Model\ReferenceExchangeRate;
use DichiaroDaMe\Domain\Value\Currency;
use DichiaroDaMe\Infrastructure\ReferenceData\BundledExchangeRateRepository;
use DichiaroDaMe\Tax\Italy\Common\OfficialExchangeRateProvider;
use DichiaroDaMe\Tax\Italy\Y2025\Y2025RuleSet;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class OfficialExchangeRateProviderTest extends TestCase
{
    public function testExactAndInterfaceLookupsAreDeterministic(): void
    {
        $provider = $this->provider();

        $first = $provider->resolve('EUR', 'USD', '2025-01-03', null)->toArray();
        $second = $provider->resolve('EUR', 'USD', '2025-01-03', null)->toArray();

        self::assertSame($first, $second);
        self::assertSame('1.0299', $first['rate']);
        self::assertSame('2025-01-03', $first['effectiveDate']);
        self::assertFalse($first['fallbackApplied']);
        self::assertSame('exact', $first['fallbackPolicy']);
        self::assertSame(
            '1.0299',
            (string) $provider->rate(
                Currency::fromString('EUR'),
                Currency::fromString('USD'),
                '2025-01-03'
            )
        );
    }

    public function testPreviousOfficialFallbackIsVisibleAndBounded(): void
    {
        $snapshot = $this->provider()
            ->resolve('EUR', 'USD', '2025-01-04', null)
            ->toArray();

        self::assertSame('1.0299', $snapshot['rate']);
        self::assertSame('2025-01-03', $snapshot['effectiveDate']);
        self::assertTrue($snapshot['fallbackApplied']);
        self::assertSame('previous_official_rate', $snapshot['fallbackPolicy']);
        self::assertNull($snapshot['manualReason']);

        $this->expectException(InvalidDomainValue::class);
        $this->provider()->resolve('EUR', 'USD', '2025-01-20', null);
    }

    public function testInverseAndIdentityRatesRemainExplicit(): void
    {
        $inverse = $this->provider()
            ->resolve('USD', 'EUR', '2025-01-03', null)
            ->toArray();
        $identity = $this->provider()
            ->resolve('EUR', 'EUR', '2025-01-04', null)
            ->toArray();

        self::assertIsString($inverse['rate']);
        self::assertSame('0.970968055150', substr($inverse['rate'], 0, 14));
        self::assertSame('bank-italy-rates-api-v1', $inverse['sourceId']);
        self::assertSame('1', $identity['rate']);
        self::assertSame('currency-identity', $identity['sourceId']);
        self::assertFalse($identity['fallbackApplied']);
    }

    public function testMotivatedManualAdjustmentIsAttributedAndStable(): void
    {
        $snapshot = $this->provider()->resolve('EUR', 'CHF', '2025-01-04', [
            'reason' => 'Official observation unavailable in the imported snapshot.',
            'rate' => '0.94',
        ])->toArray();

        self::assertSame('0.94', $snapshot['rate']);
        self::assertSame('manual-adjustment', $snapshot['sourceId']);
        self::assertSame('manual_adjustment', $snapshot['fallbackPolicy']);
        self::assertTrue($snapshot['fallbackApplied']);
        self::assertSame(
            'Official observation unavailable in the imported snapshot.',
            $snapshot['manualReason']
        );
        self::assertNull($snapshot['datasetSha256']);
    }

    /**
     * @dataProvider invalidManualProvider
     * @param array<string,mixed> $manual
     */
    public function testManualAdjustmentFailsClosed(array $manual): void
    {
        $this->expectException(InvalidDomainValue::class);
        $this->provider()->resolve('EUR', 'USD', '2025-01-04', $manual);
    }

    /** @return iterable<string,array{array<string,mixed>}> */
    public function invalidManualProvider(): iterable
    {
        yield 'empty reason' => [['rate' => '1', 'reason' => ' ']];
        yield 'numeric rate' => [['rate' => 1, 'reason' => 'Synthetic reason']];
        yield 'extra key' => [[
            'rate' => '1',
            'reason' => 'Synthetic reason',
            'hidden' => 'value',
        ]];
    }

    public function testBundledRepositoryIsReadOnly(): void
    {
        $this->expectException(RuntimeException::class);
        $this->repository()->import([]);
    }

    private function provider(): OfficialExchangeRateProvider
    {
        return new OfficialExchangeRateProvider(
            $this->repository(),
            Y2025RuleSet::manifest()
        );
    }

    private function repository(): BundledExchangeRateRepository
    {
        return new BundledExchangeRateRepository([
            ReferenceExchangeRate::fromArray([
                'baseCurrency' => 'EUR',
                'quoteCurrency' => 'USD',
                'referenceDate' => '2025-01-03',
                'rate' => '1.0299',
                'sourceId' => 'bank-italy-rates-api-v1',
                'datasetSha256' => str_repeat('a', 64),
            ]),
        ]);
    }
}
