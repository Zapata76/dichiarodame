<?php

declare(strict_types=1);

/**
 * Purpose: Signals a canonical value or entity invariant violation.
 * Boundaries:
 * - Reports only the field name and invariant, never the rejected source value.
 */

namespace DichiaroDaMe\Domain\Error;

final class InvalidDomainValue extends DomainError
{
    public function __construct(string $field, string $invariant)
    {
        parent::__construct(
            'INVALID_DOMAIN_VALUE',
            'A canonical domain invariant was violated.',
            ['field' => $field, 'invariant' => $invariant]
        );
    }
}
