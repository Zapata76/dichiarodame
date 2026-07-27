<?php

declare(strict_types=1);

/**
 * Purpose: Verifies exact decimal arithmetic and conservation properties without floats.
 * Boundaries:
 * - Uses deterministic synthetic integers and no fiscal rounding assumptions.
 */

namespace DichiaroDaMe\Tests\Domain\Value;

use DichiaroDaMe\Domain\Error\InvalidDomainValue;
use DichiaroDaMe\Domain\Value\DecimalMath;
use PHPUnit\Framework\TestCase;

final class DecimalMathTest extends TestCase
{
    /**
     * @dataProvider arithmeticProvider
     */
    public function testExactArithmetic(
        string $operation,
        string $left,
        string $right,
        string $expected
    ): void {
        $actual = $operation === 'add'
            ? DecimalMath::add($left, $right)
            : ($operation === 'subtract'
                ? DecimalMath::subtract($left, $right)
                : DecimalMath::multiply($left, $right));
        self::assertSame($expected, $actual);
    }

    /**
     * @return iterable<string,array{string,string,string,string}>
     */
    public function arithmeticProvider(): iterable
    {
        yield 'aligned addition' => ['add', '1.25', '2.5', '3.75'];
        yield 'opposite signs' => ['add', '2.5', '-3.75', '-1.25'];
        yield 'negative subtraction' => ['subtract', '-2', '-3.5', '1.5'];
        yield 'large integers' => ['add', '99999999999999999999', '1', '100000000000000000000'];
        yield 'scaled product' => ['multiply', '-12.5', '0.04', '-0.5'];
    }

    public function testDivisionRequiresExplicitScaleAndRounding(): void
    {
        self::assertSame('0.3333', DecimalMath::divide('1', '3', 4, 'truncate'));
        self::assertSame('0.67', DecimalMath::divide('2', '3', 2, 'half_up'));
        self::assertSame('25', DecimalMath::divide('100', '4', 4, 'half_up'));
    }

    public function testAdditionAndSubtractionConserveDeterministicValues(): void
    {
        for ($index = -100; $index <= 100; $index++) {
            $left = (string) $index;
            $right = (string) (100 - $index);
            $sum = DecimalMath::add($left, $right);
            self::assertSame($left, DecimalMath::subtract($sum, $right));
        }
    }

    public function testInvalidDivisionFailsClosed(): void
    {
        $this->expectException(InvalidDomainValue::class);
        DecimalMath::divide('1', '0', 2, 'half_up');
    }
}
