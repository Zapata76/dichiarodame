<?php

declare(strict_types=1);

/**
 * Purpose: Defines the minimal statement operations required by MyISAM migrations.
 * Boundaries:
 * - Carries only public schema/reference migration metadata, never fiscal payloads.
 */

namespace DichiaroDaMe\Infrastructure\Database;

interface DatabaseExecutor
{
    public function hasMigration(string $version, string $checksum): bool;

    public function execute(string $statement): void;

    public function recordMigration(string $version, string $checksum): void;
}
