<?php

declare(strict_types=1);

/**
 * Purpose: Applies public-reference migrations idempotently without transactions.
 * Responsibilities:
 * - Execute repository statements in deterministic order.
 * - Record a migration only after all of its statements succeed.
 * Boundaries:
 * - Must not rely on rollback, foreign keys, or fiscal/user data.
 */

namespace DichiaroDaMe\Infrastructure\Database;

final class MigrationRunner
{
    /** @var DatabaseExecutor */
    private $database;

    public function __construct(DatabaseExecutor $database)
    {
        $this->database = $database;
    }

    /**
     * @param list<Migration> $migrations
     * @return list<string>
     */
    public function run(array $migrations): array
    {
        $applied = [];
        foreach ($migrations as $migration) {
            if ($this->database->hasMigration($migration->version(), $migration->checksum())) {
                continue;
            }
            foreach ($migration->statements() as $statement) {
                $this->database->execute($statement);
            }
            $this->database->recordMigration($migration->version(), $migration->checksum());
            $applied[] = $migration->version();
        }
        return $applied;
    }
}
