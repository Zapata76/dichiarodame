<?php

declare(strict_types=1);

/**
 * Purpose: Represents an arbitrary-precision canonical decimal string.
 * Responsibilities:
 * - Normalize sign, leading zeroes, and trailing fractional zeroes without floats.
 * - Compare decimal values using string operations only.
 * Boundaries:
 * - Performs no locale parsing, rounding, currency conversion, or infrastructure I/O.
 */

namespace DichiaroDaMe\Domain\Value;

use DichiaroDaMe\Domain\Error\InvalidDomainValue;
use JsonSerializable;

final class Decimal implements JsonSerializable
{
    /** @var string */
    private $value;

    private function __construct(string $value)
    {
        $this->value = $value;
    }

    public static function fromString(string $value): self
    {
        if (preg_match('/^[+-]?\d+(?:\.\d+)?$/D', $value) !== 1) {
            throw new InvalidDomainValue('decimal', 'plain decimal string');
        }
        $negative = substr($value, 0, 1) === '-';
        $unsigned = ltrim($value, '+-');
        $parts = explode('.', $unsigned, 2);
        $integer = ltrim($parts[0], '0');
        $integer = $integer === '' ? '0' : $integer;
        $fraction = isset($parts[1]) ? rtrim($parts[1], '0') : '';
        $normalized = $integer . ($fraction === '' ? '' : '.' . $fraction);
        if ($negative && $normalized !== '0') {
            $normalized = '-' . $normalized;
        }
        return new self($normalized);
    }

    public function compareTo(self $other): int
    {
        $leftSign = $this->sign();
        $rightSign = $other->sign();
        if ($leftSign !== $rightSign) {
            return $leftSign < $rightSign ? -1 : 1;
        }
        if ($leftSign === 0) {
            return 0;
        }
        $absolute = self::compareAbsolute($this->absolute(), $other->absolute());
        return $leftSign < 0 ? -$absolute : $absolute;
    }

    public function isZero(): bool
    {
        return $this->value === '0';
    }

    public function isPositive(): bool
    {
        return $this->sign() > 0;
    }

    public function isNegative(): bool
    {
        return $this->sign() < 0;
    }

    public function equals(self $other): bool
    {
        return $this->value === (string) $other;
    }

    public function jsonSerialize(): string
    {
        return $this->value;
    }

    public function __toString(): string
    {
        return $this->value;
    }

    private function sign(): int
    {
        if ($this->value === '0') {
            return 0;
        }
        return substr($this->value, 0, 1) === '-' ? -1 : 1;
    }

    private function absolute(): string
    {
        return ltrim($this->value, '-');
    }

    private static function compareAbsolute(string $left, string $right): int
    {
        list($leftInteger, $leftFraction) = self::parts($left);
        list($rightInteger, $rightFraction) = self::parts($right);
        if (strlen($leftInteger) !== strlen($rightInteger)) {
            return strlen($leftInteger) < strlen($rightInteger) ? -1 : 1;
        }
        $integerComparison = strcmp($leftInteger, $rightInteger);
        if ($integerComparison !== 0) {
            return $integerComparison < 0 ? -1 : 1;
        }
        $scale = max(strlen($leftFraction), strlen($rightFraction));
        $fractionComparison = strcmp(
            str_pad($leftFraction, $scale, '0'),
            str_pad($rightFraction, $scale, '0')
        );
        return $fractionComparison <=> 0;
    }

    /**
     * @return array{string,string}
     */
    private static function parts(string $value): array
    {
        $parts = explode('.', $value, 2);
        return [$parts[0], isset($parts[1]) ? $parts[1] : ''];
    }
}
