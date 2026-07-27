<?php

declare(strict_types=1);

/**
 * Purpose: Defines deterministic completion states for validation and reconciliation results.
 * Boundaries:
 * - Does not map statuses to UI, HTTP, tax forms, or persistence.
 */

namespace DichiaroDaMe\Domain\Type;

final class OutcomeStatus
{
    public const COMPLETE = 'complete';
    public const NEEDS_REVIEW = 'needs_review';
    public const BLOCKED = 'blocked';

    /**
     * @param list<array<string,string>> $blockers
     * @param list<array<string,string>> $warnings
     */
    public static function fromFindings(array $blockers, array $warnings): string
    {
        if ($blockers !== []) {
            return self::BLOCKED;
        }
        return $warnings === [] ? self::COMPLETE : self::NEEDS_REVIEW;
    }

    private function __construct()
    {
    }
}
