<?php

declare(strict_types=1);

/**
 * Purpose: Loads controlled SQL migration files into immutable migration objects.
 * Responsibilities:
 * - Sort migration filenames deterministically and compute SHA-256 checksums.
 * - Split repository-owned statements after removing line comments.
 * Boundaries:
 * - Must not parse user input or accept runtime-selected paths.
 */

namespace DichiaroDaMe\Infrastructure\Database;

use RuntimeException;

final class MigrationLoader
{
    /**
     * @return list<Migration>
     */
    public function load(string $directory): array
    {
        $paths = glob(rtrim($directory, '/\\') . '/*.sql');
        if ($paths === false) {
            throw new RuntimeException('Unable to list migration directory.');
        }
        sort($paths, SORT_STRING);
        $migrations = [];
        foreach ($paths as $path) {
            $source = file_get_contents($path);
            if (!is_string($source)) {
                throw new RuntimeException('Unable to read migration.');
            }
            $migrations[] = new Migration(
                (string) pathinfo($path, PATHINFO_FILENAME),
                hash('sha256', $source),
                $this->splitStatements($source)
            );
        }
        return $migrations;
    }

    /**
     * @return list<string>
     */
    public function splitStatements(string $source): array
    {
        $withoutComments = preg_replace('/^\s*--[^\r\n]*(?:\r?\n|$)/m', '', $source);
        if (!is_string($withoutComments)) {
            throw new RuntimeException('Unable to normalize migration.');
        }
        $statements = [];
        foreach (explode(';', $withoutComments) as $statement) {
            $trimmed = trim($statement);
            if ($trimmed !== '') {
                $statements[] = $trimmed;
            }
        }
        return $statements;
    }
}
