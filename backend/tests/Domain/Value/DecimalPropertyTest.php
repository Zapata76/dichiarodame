<?php

declare(strict_types=1);

/**
 * Purpose: Exercises canonical decimal normalization and ordering properties.
 * Boundaries:
 * - Uses deterministic synthetic strings and no binary floating-point values.
 */

namespace DichiaroDaMe\Tests\Domain\Value;

use DichiaroDaMe\Domain\Error\InvalidDomainValue;
use DichiaroDaMe\Domain\Value\Decimal;
use PHPUnit\Framework\TestCase;

final class DecimalPropertyTest extends TestCase
{
    /**
     * @dataProvider normalizationProvider
     */
    public function testNormalizationIsCanonicalAndIdempotent(
        string $input,
        string $expected
    ): void {
        $normalized = Decimal::fromString($input);

        self::assertSame($expected, (string) $normalized);
        self::assertSame(
            $expected,
            (string) Decimal::fromString((string) $normalized)
        );
    }

    /**
     * @return iterable<string,array{string,string}>
     */
    public function normalizationProvider(): iterable
    {
        yield 'zero' => ['0', '0'];
        yield 'negative zero' => ['-000.000', '0'];
        yield 'positive sign' => ['+0012.3400', '12.34'];
        yield 'small negative' => ['-000.0100', '-0.01'];
        yield 'large exact' => ['999999999999999999.00000100', '999999999999999999.000001'];
    }

    /**
     * @dataProvider comparisonProvider
     */
    public function testComparisonIsAntisymmetricAndReflexive(
        string $left,
        string $right
    ): void {
        $leftValue = Decimal::fromString($left);
        $rightValue = Decimal::fromString($right);
        $forward = $leftValue->compareTo($rightValue);
        $backward = $rightValue->compareTo($leftValue);

        self::assertSame(-$forward, $backward);
        self::assertSame(0, $leftValue->compareTo($leftValue));
    }

    /**
     * @return iterable<string,array{string,string}>
     */
    public function comparisonProvider(): iterable
    {
        $values = ['-100', '-1.25', '-0.01', '0', '0.01', '1.2', '1.21', '100'];
        foreach ($values as $leftIndex => $left) {
            foreach ($values as $rightIndex => $right) {
                yield $leftIndex . ':' . $rightIndex => [$left, $right];
            }
        }
    }

    /**
     * @dataProvider invalidProvider
     */
    public function testRejectsNonPlainOrNonCanonicalizableInput(string $input): void
    {
        $this->expectException(InvalidDomainValue::class);
        Decimal::fromString($input);
    }

    /**
     * @return iterable<string,array{string}>
     */
    public function invalidProvider(): iterable
    {
        yield 'empty' => [''];
        yield 'space' => [' 1'];
        yield 'exponent' => ['1e3'];
        yield 'comma' => ['1,25'];
        yield 'fraction only' => ['.5'];
        yield 'not a number token' => ['NaN'];
    }
}
