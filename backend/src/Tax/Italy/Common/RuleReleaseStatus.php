<?php

declare(strict_types=1);

/**
 * Purpose: Declares the governed lifecycle values for an Italian tax rule release.
 * Boundaries:
 * - Does not infer a status from the clock or a current-year global.
 */

namespace DichiaroDaMe\Tax\Italy\Common;

use DichiaroDaMe\Domain\Error\InvalidDomainValue;

final class RuleReleaseStatus
{
    public const DRAFT = 'draft';
    public const VALIDATED = 'validated';
    public const RELEASED = 'released';
    public const DEPRECATED = 'deprecated';

    /** @return list<string> */
    public static function values(): array
    {
        return [self::DRAFT, self::VALIDATED, self::RELEASED, self::DEPRECATED];
    }

    public static function assert(string $status): void
    {
        if (!in_array($status, self::values(), true)) {
            throw new InvalidDomainValue('ruleSetStatus', 'governed release status');
        }
    }

    private function __construct()
    {
    }
}
