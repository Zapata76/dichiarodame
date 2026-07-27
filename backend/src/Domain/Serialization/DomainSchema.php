<?php

declare(strict_types=1);

/**
 * Purpose: Provides the canonical domain schema version shared by serialized records.
 * Boundaries:
 * - Version changes require explicit migration and compatibility work.
 */

namespace DichiaroDaMe\Domain\Serialization;

final class DomainSchema
{
    public const VERSION = '1.0.0';

    private function __construct()
    {
    }
}
