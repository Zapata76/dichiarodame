<?php

declare(strict_types=1);

/**
 * Purpose: Defines the explicit processing state of a canonical or raw record.
 * Boundaries:
 * - Unsupported and blocked states may never be collapsed into a success state.
 */

namespace DichiaroDaMe\Domain\Type;

use DichiaroDaMe\Domain\Error\InvalidDomainValue;

final class EventStatus
{
    public const NORMALIZED = 'normalized';
    public const WARNING = 'warning';
    public const UNSUPPORTED = 'unsupported';
    public const BLOCKED = 'blocked';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return [
            self::NORMALIZED,
            self::WARNING,
            self::UNSUPPORTED,
            self::BLOCKED,
        ];
    }

    public static function assert(string $value): void
    {
        if (!in_array($value, self::values(), true)) {
            throw new InvalidDomainValue('status', 'known event status');
        }
    }
}
