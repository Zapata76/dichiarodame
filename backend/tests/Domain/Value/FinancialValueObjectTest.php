<?php

declare(strict_types=1);

/**
 * Purpose: Verifies Money, Quantity, exchange-rate, percentage, and currency invariants.
 * Boundaries:
 * - Uses synthetic values and never performs fiscal calculations.
 */

namespace DichiaroDaMe\Tests\Domain\Value;

use DichiaroDaMe\Domain\Error\InvalidDomainValue;
use DichiaroDaMe\Domain\Value\Currency;
use DichiaroDaMe\Domain\Value\ExchangeRateValue;
use DichiaroDaMe\Domain\Value\Money;
use DichiaroDaMe\Domain\Value\Percentage;
use DichiaroDaMe\Domain\Value\Quantity;
use PHPUnit\Framework\TestCase;

final class FinancialValueObjectTest extends TestCase
{
    public function testMoneyAndQuantitySerializeOnlyCanonicalStrings(): void
    {
        $money = Money::fromArray(['amount' => '-0010.5000', 'currency' => 'USD']);
        $quantity = Quantity::fromString('+0004.2500');

        self::assertSame(
            ['amount' => '-10.5', 'currency' => 'USD'],
            $money->jsonSerialize()
        );
        self::assertSame('4.25', (string) $quantity);
        self::assertTrue($money->equals(new Money(
            \DichiaroDaMe\Domain\Value\Decimal::fromString('-10.5'),
            Currency::fromString('USD')
        )));
    }

    public function testRateAndPercentageAcceptTheirInclusiveBoundaries(): void
    {
        self::assertSame('0.0001', (string) ExchangeRateValue::fromString('0.00010'));
        self::assertSame('0', (string) Percentage::fromString('0.00'));
        self::assertSame('100', (string) Percentage::fromString('100.000'));
    }

    /**
     * @dataProvider invalidBoundedValueProvider
     */
    public function testBoundedValuesRejectInvalidInput(string $kind, string $value): void
    {
        $this->expectException(InvalidDomainValue::class);
        if ($kind === 'rate') {
            ExchangeRateValue::fromString($value);
            return;
        }
        Percentage::fromString($value);
    }

    /**
     * @return iterable<string,array{string,string}>
     */
    public function invalidBoundedValueProvider(): iterable
    {
        yield 'zero rate' => ['rate', '0'];
        yield 'negative rate' => ['rate', '-1'];
        yield 'negative percentage' => ['percentage', '-0.01'];
        yield 'percentage above one hundred' => ['percentage', '100.01'];
    }

    public function testCurrencyRejectsNonUppercaseOrNonThreeLetterCodes(): void
    {
        $this->expectException(InvalidDomainValue::class);
        Currency::fromString('usd');
    }
}
