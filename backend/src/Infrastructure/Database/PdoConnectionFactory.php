<?php

declare(strict_types=1);

/**
 * Purpose: Creates a strict PDO connection for public MyISAM reference data.
 * Boundaries:
 * - Reads credentials only from process environment and never logs them.
 */

namespace DichiaroDaMe\Infrastructure\Database;

use PDO;
use RuntimeException;

final class PdoConnectionFactory
{
    public function fromEnvironment(): PDO
    {
        $dsn = getenv('DDM_DB_DSN');
        $user = getenv('DDM_DB_USER');
        $password = getenv('DDM_DB_PASSWORD');
        if (!is_string($dsn) || $dsn === '') {
            throw new RuntimeException('DDM_DB_DSN is required for migrations.');
        }
        return new PDO(
            $dsn,
            is_string($user) ? $user : '',
            is_string($password) ? $password : '',
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]
        );
    }
}
