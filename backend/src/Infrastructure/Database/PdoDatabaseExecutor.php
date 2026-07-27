<?php

declare(strict_types=1);

/**
 * Purpose: Executes and records public-reference schema migrations through PDO.
 * Boundaries:
 * - SQL is confined here/migration files and bind values contain migration metadata only.
 */

namespace DichiaroDaMe\Infrastructure\Database;

use PDO;
use PDOException;

final class PdoDatabaseExecutor implements DatabaseExecutor
{
    /** @var PDO */
    private $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    public function hasMigration(string $version, string $checksum): bool
    {
        try {
            $statement = $this->pdo->prepare(
                'SELECT checksum_sha256 FROM ddm_schema_versions WHERE version = :version'
            );
            $statement->execute(['version' => $version]);
            $stored = $statement->fetchColumn();
            return is_string($stored) && hash_equals($stored, $checksum);
        } catch (PDOException $error) {
            if ($this->isMissingTable($error)) {
                return false;
            }
            throw $error;
        }
    }

    public function execute(string $statement): void
    {
        $this->pdo->exec($statement);
    }

    public function recordMigration(string $version, string $checksum): void
    {
        $statement = $this->pdo->prepare(
            'INSERT INTO ddm_schema_versions (version, checksum_sha256, applied_at) '
            . 'VALUES (:version, :checksum, UTC_TIMESTAMP())'
        );
        $statement->execute([
            'version' => $version,
            'checksum' => $checksum,
        ]);
    }

    private function isMissingTable(PDOException $error): bool
    {
        $driverCode = isset($error->errorInfo[1]) ? (int) $error->errorInfo[1] : 0;
        return $driverCode === 1146;
    }
}
