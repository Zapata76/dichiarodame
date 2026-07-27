<?php

declare(strict_types=1);

/**
 * Purpose: Represents an explicitly unsupported source record at a domain boundary.
 * Boundaries:
 * - Does not silently discard the record or expose its original field values.
 */

namespace DichiaroDaMe\Domain\Error;

final class UnsupportedRecordError extends DomainError
{
    public function __construct(string $recordType)
    {
        parent::__construct(
            'UNSUPPORTED_RECORD',
            'The source record type is not supported.',
            ['recordType' => $recordType]
        );
    }
}
