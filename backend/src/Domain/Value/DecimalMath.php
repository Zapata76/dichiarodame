<?php

declare(strict_types=1);

/**
 * Purpose: Performs exact arithmetic on canonical decimal strings without binary floats.
 * Responsibilities:
 * - Add, subtract, multiply, divide, compare, and normalize signed decimal strings.
 * Boundaries:
 * - Division scale and rounding are explicit inputs; no fiscal rounding policy is embedded.
 */

namespace DichiaroDaMe\Domain\Value;

use DichiaroDaMe\Domain\Error\InvalidDomainValue;

final class DecimalMath
{
    public static function add(string $left, string $right): string
    {
        list($leftSign, $leftDigits, $leftScale) = self::parts($left);
        list($rightSign, $rightDigits, $rightScale) = self::parts($right);
        $scale = max($leftScale, $rightScale);
        $leftDigits .= str_repeat('0', $scale - $leftScale);
        $rightDigits .= str_repeat('0', $scale - $rightScale);
        if ($leftSign === $rightSign) {
            return self::format(
                self::addMagnitude($leftDigits, $rightDigits),
                $scale,
                $leftSign
            );
        }
        $comparison = self::compareMagnitude($leftDigits, $rightDigits);
        if ($comparison === 0) {
            return '0';
        }
        $larger = $comparison > 0 ? $leftDigits : $rightDigits;
        $smaller = $comparison > 0 ? $rightDigits : $leftDigits;
        $sign = $comparison > 0 ? $leftSign : $rightSign;
        return self::format(self::subtractMagnitude($larger, $smaller), $scale, $sign);
    }

    public static function subtract(string $left, string $right): string
    {
        return self::add($left, self::negate($right));
    }

    public static function multiply(string $left, string $right): string
    {
        list($leftSign, $leftDigits, $leftScale) = self::parts($left);
        list($rightSign, $rightDigits, $rightScale) = self::parts($right);
        if ($leftDigits === '0' || $rightDigits === '0') {
            return '0';
        }
        $result = array_fill(0, strlen($leftDigits) + strlen($rightDigits), 0);
        for ($leftIndex = strlen($leftDigits) - 1; $leftIndex >= 0; $leftIndex--) {
            for ($rightIndex = strlen($rightDigits) - 1; $rightIndex >= 0; $rightIndex--) {
                $position = $leftIndex + $rightIndex + 1;
                $result[$position] += ((int) $leftDigits[$leftIndex])
                    * ((int) $rightDigits[$rightIndex]);
            }
        }
        for ($index = count($result) - 1; $index > 0; $index--) {
            $result[$index - 1] += intdiv($result[$index], 10);
            $result[$index] %= 10;
        }
        return self::format(
            ltrim(implode('', $result), '0') ?: '0',
            $leftScale + $rightScale,
            $leftSign * $rightSign
        );
    }

    public static function divide(
        string $left,
        string $right,
        int $scale,
        string $rounding
    ): string {
        if ($scale < 0 || $scale > 18) {
            throw new InvalidDomainValue('costScale', 'integer between zero and eighteen');
        }
        if (!in_array($rounding, ['truncate', 'half_up'], true)) {
            throw new InvalidDomainValue('rounding', 'truncate or half_up');
        }
        list($leftSign, $leftDigits, $leftScale) = self::parts($left);
        list($rightSign, $rightDigits, $rightScale) = self::parts($right);
        if ($rightDigits === '0') {
            throw new InvalidDomainValue('divisor', 'non-zero decimal');
        }
        $exponent = $scale + $rightScale - $leftScale;
        $numerator = $leftDigits;
        $denominator = $rightDigits;
        if ($exponent >= 0) {
            $numerator .= str_repeat('0', $exponent);
        } else {
            $denominator .= str_repeat('0', -$exponent);
        }
        list($quotient, $remainder) = self::divideMagnitude($numerator, $denominator);
        if (
            $rounding === 'half_up'
            && self::compareMagnitude(self::addMagnitude($remainder, $remainder), $denominator) >= 0
        ) {
            $quotient = self::addMagnitude($quotient, '1');
        }
        return self::format($quotient, $scale, $leftSign * $rightSign);
    }

    public static function absolute(string $value): string
    {
        return ltrim((string) Decimal::fromString($value), '-');
    }

    public static function compare(string $left, string $right): int
    {
        return Decimal::fromString($left)->compareTo(Decimal::fromString($right));
    }

    public static function minimum(string $left, string $right): string
    {
        return self::compare($left, $right) <= 0
            ? (string) Decimal::fromString($left)
            : (string) Decimal::fromString($right);
    }

    private static function negate(string $value): string
    {
        $normalized = (string) Decimal::fromString($value);
        if ($normalized === '0') {
            return '0';
        }
        return substr($normalized, 0, 1) === '-'
            ? substr($normalized, 1)
            : '-' . $normalized;
    }

    /**
     * @return array{int,string,int}
     */
    private static function parts(string $value): array
    {
        $normalized = (string) Decimal::fromString($value);
        $sign = substr($normalized, 0, 1) === '-' ? -1 : 1;
        $unsigned = ltrim($normalized, '-');
        $parts = explode('.', $unsigned, 2);
        $fraction = isset($parts[1]) ? $parts[1] : '';
        return [$sign, ltrim($parts[0] . $fraction, '0') ?: '0', strlen($fraction)];
    }

    private static function format(string $digits, int $scale, int $sign): string
    {
        $digits = ltrim($digits, '0') ?: '0';
        if ($scale > 0) {
            $digits = str_pad($digits, $scale + 1, '0', STR_PAD_LEFT);
            $digits = substr($digits, 0, -$scale) . '.' . substr($digits, -$scale);
        }
        if ($sign < 0 && trim($digits, '0.') !== '') {
            $digits = '-' . $digits;
        }
        return (string) Decimal::fromString($digits);
    }

    private static function addMagnitude(string $left, string $right): string
    {
        $leftIndex = strlen($left) - 1;
        $rightIndex = strlen($right) - 1;
        $carry = 0;
        $result = '';
        while ($leftIndex >= 0 || $rightIndex >= 0 || $carry > 0) {
            $sum = $carry;
            $sum += $leftIndex >= 0 ? (int) $left[$leftIndex--] : 0;
            $sum += $rightIndex >= 0 ? (int) $right[$rightIndex--] : 0;
            $result = (string) ($sum % 10) . $result;
            $carry = intdiv($sum, 10);
        }
        return ltrim($result, '0') ?: '0';
    }

    private static function subtractMagnitude(string $larger, string $smaller): string
    {
        $largerIndex = strlen($larger) - 1;
        $smallerIndex = strlen($smaller) - 1;
        $borrow = 0;
        $result = '';
        while ($largerIndex >= 0) {
            $digit = (int) $larger[$largerIndex--] - $borrow;
            $digit -= $smallerIndex >= 0 ? (int) $smaller[$smallerIndex--] : 0;
            if ($digit < 0) {
                $digit += 10;
                $borrow = 1;
            } else {
                $borrow = 0;
            }
            $result = (string) $digit . $result;
        }
        return ltrim($result, '0') ?: '0';
    }

    private static function compareMagnitude(string $left, string $right): int
    {
        $left = ltrim($left, '0') ?: '0';
        $right = ltrim($right, '0') ?: '0';
        if (strlen($left) !== strlen($right)) {
            return strlen($left) < strlen($right) ? -1 : 1;
        }
        return strcmp($left, $right) <=> 0;
    }

    /**
     * @return array{string,string}
     */
    private static function divideMagnitude(string $numerator, string $denominator): array
    {
        $quotient = '';
        $remainder = '0';
        foreach (str_split(ltrim($numerator, '0') ?: '0') as $digit) {
            $remainder = ltrim($remainder . $digit, '0') ?: '0';
            $quotientDigit = 0;
            while (self::compareMagnitude($remainder, $denominator) >= 0) {
                $remainder = self::subtractMagnitude($remainder, $denominator);
                $quotientDigit++;
            }
            $quotient .= (string) $quotientDigit;
        }
        return [ltrim($quotient, '0') ?: '0', $remainder];
    }

    private function __construct()
    {
    }
}
