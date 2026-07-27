<?php

declare(strict_types=1);

/**
 * Purpose: Defines broker-neutral canonical economic event types.
 * Boundaries:
 * - Includes an explicit unsupported type and no tax-form classifications.
 */

namespace DichiaroDaMe\Domain\Type;

use DichiaroDaMe\Domain\Error\InvalidDomainValue;

final class EventType
{
    public const TRADE = 'trade';
    public const DIVIDEND = 'dividend';
    public const INTEREST = 'interest';
    public const WITHHOLDING_TAX = 'withholding_tax';
    public const FEE = 'fee';
    public const CASH_MOVEMENT = 'cash_movement';
    public const FX_CONVERSION = 'fx_conversion';
    public const TRANSFER_IN = 'transfer_in';
    public const TRANSFER_OUT = 'transfer_out';
    public const CORPORATE_ACTION = 'corporate_action';
    public const POSITION_SNAPSHOT = 'position_snapshot';
    public const UNSUPPORTED = 'unsupported';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return [
            self::TRADE,
            self::DIVIDEND,
            self::INTEREST,
            self::WITHHOLDING_TAX,
            self::FEE,
            self::CASH_MOVEMENT,
            self::FX_CONVERSION,
            self::TRANSFER_IN,
            self::TRANSFER_OUT,
            self::CORPORATE_ACTION,
            self::POSITION_SNAPSHOT,
            self::UNSUPPORTED,
        ];
    }

    public static function assert(string $value): void
    {
        if (!in_array($value, self::values(), true)) {
            throw new InvalidDomainValue('eventType', 'known canonical event type');
        }
    }
}
