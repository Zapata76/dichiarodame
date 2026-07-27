<?php

declare(strict_types=1);

/**
 * Purpose: Applies idempotent public-reference MyISAM migrations from the CLI.
 * Boundaries:
 * - Requires environment credentials and never accepts or persists fiscal payloads.
 */

use DichiaroDaMe\Infrastructure\Database\MigrationLoader;
use DichiaroDaMe\Infrastructure\Database\MigrationRunner;
use DichiaroDaMe\Infrastructure\Database\PdoConnectionFactory;
use DichiaroDaMe\Infrastructure\Database\PdoDatabaseExecutor;

require dirname(__DIR__) . '/vendor/autoload.php';

$pdo = (new PdoConnectionFactory())->fromEnvironment();
$database = new PdoDatabaseExecutor($pdo);
$migrations = (new MigrationLoader())->load(dirname(__DIR__) . '/database/migrations');
$applied = (new MigrationRunner($database))->run($migrations);
fwrite(STDOUT, sprintf("Applied %d public-reference migration(s).\n", count($applied)));
