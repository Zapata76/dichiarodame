<?php

declare(strict_types=1);

/**
 * Purpose: Classifies a source document by local workflow role.
 * Boundaries:
 * - Does not retain an original filename or imply broker-specific semantics.
 */

namespace DichiaroDaMe\Domain\Type;

use DichiaroDaMe\Domain\Error\InvalidDomainValue;

final class DocumentRole
{
    public const ACTIVITY = 'activity';
    public const CASH = 'cash';
    public const POSITIONS = 'positions';
    public const TAX_REPORT = 'tax_report';
    public const PRIOR_STATE = 'prior_state';
    public const SUPPLEMENTAL = 'supplemental';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return [
            self::ACTIVITY,
            self::CASH,
            self::POSITIONS,
            self::TAX_REPORT,
            self::PRIOR_STATE,
            self::SUPPLEMENTAL,
        ];
    }

    public static function assert(string $value): void
    {
        if (!in_array($value, self::values(), true)) {
            throw new InvalidDomainValue('documentRole', 'known document role');
        }
    }
}
