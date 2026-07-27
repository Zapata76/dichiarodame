<?php

declare(strict_types=1);

/**
 * Purpose: Chooses configured public PDO reference data or the bundled read-only snapshot.
 * Boundaries:
 * - Selection occurs only at composition; neither path contains fiscal/user persistence.
 */

namespace DichiaroDaMe\Infrastructure\ReferenceData;

use DichiaroDaMe\Domain\Port\ReferenceExchangeRateRepository;
use DichiaroDaMe\Infrastructure\Database\PdoConnectionFactory;

final class ReferenceRepositoryFactory
{
    public function create(string $bundledPath): ReferenceExchangeRateRepository
    {
        $dsn = getenv('DDM_DB_DSN');
        if (is_string($dsn) && $dsn !== '') {
            return new PdoExchangeRateRepository(
                (new PdoConnectionFactory())->fromEnvironment()
            );
        }
        return BundledExchangeRateRepository::fromFile($bundledPath);
    }
}
