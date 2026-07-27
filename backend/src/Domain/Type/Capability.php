<?php

declare(strict_types=1);

/**
 * Purpose: Defines source-adapter capabilities independently from a broker.
 * Boundaries:
 * - Capability declarations describe source facts, never fiscal correctness.
 */

namespace DichiaroDaMe\Domain\Type;

use DichiaroDaMe\Domain\Error\InvalidDomainValue;

final class Capability
{
    public const TRADES = 'trades';
    public const DIVIDENDS = 'dividends';
    public const INTEREST = 'interest';
    public const WITHHOLDING_TAXES = 'withholding_taxes';
    public const FEES = 'fees';
    public const CASH = 'cash';
    public const FX = 'fx';
    public const TRANSFERS = 'transfers';
    public const CORPORATE_ACTIONS = 'corporate_actions';
    public const POSITIONS = 'positions';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return [
            self::TRADES,
            self::DIVIDENDS,
            self::INTEREST,
            self::WITHHOLDING_TAXES,
            self::FEES,
            self::CASH,
            self::FX,
            self::TRANSFERS,
            self::CORPORATE_ACTIONS,
            self::POSITIONS,
        ];
    }

    public static function assert(string $value): void
    {
        if (!in_array($value, self::values(), true)) {
            throw new InvalidDomainValue('capability', 'known adapter capability');
        }
    }
}
