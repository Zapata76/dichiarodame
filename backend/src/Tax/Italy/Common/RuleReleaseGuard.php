<?php

declare(strict_types=1);

/**
 * Purpose: Prevents in-place mutation of a published rule-set version.
 * Boundaries:
 * - New patch versions remain possible; only same-version released content is locked.
 */

namespace DichiaroDaMe\Tax\Italy\Common;

use DichiaroDaMe\Domain\Error\InvalidDomainValue;

final class RuleReleaseGuard
{
    public function assertReplacementAllowed(
        RuleSetManifest $current,
        RuleSetManifest $candidate
    ): void {
        if (
            $current->status() === RuleReleaseStatus::RELEASED
            && $current->version() === $candidate->version()
            && $current->semanticHash() !== $candidate->semanticHash()
        ) {
            throw new InvalidDomainValue(
                'ruleSetVersion',
                'released versions are immutable; publish a new patch'
            );
        }
    }
}
