<?php

declare(strict_types=1);

/**
 * Purpose: Defines the minimal fetch boundary for allowlisted public JSON reference data.
 * Boundaries:
 * - Carries no imported document, fiscal request, credential, or generic browser traffic.
 */

namespace DichiaroDaMe\Infrastructure\ReferenceData;

interface PublicJsonClient
{
    public function get(string $url): string;
}
