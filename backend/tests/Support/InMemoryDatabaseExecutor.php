<?php

declare(strict_types=1);

/**
 * Purpose: Records synthetic migration operations for deterministic unit tests.
 * Boundaries:
 * - Never opens a database connection or receives fiscal/user payloads.
 */

namespace DichiaroDaMe\Tests\Support;

use DichiaroDaMe\Infrastructure\Database\DatabaseExecutor;

final class InMemoryDatabaseExecutor implements DatabaseExecutor
{
    /** @var list<string> */
    public $statements = [];
    /** @var array<string,string> */
    public $versions = [];

    public function hasMigration(string $version, string $checksum): bool
    {
        return isset($this->versions[$version])
            && hash_equals($this->versions[$version], $checksum);
    }

    public function execute(string $statement): void
    {
        $this->statements[] = $statement;
    }

    public function recordMigration(string $version, string $checksum): void
    {
        $this->versions[$version] = $checksum;
    }
}
