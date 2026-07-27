<?php

declare(strict_types=1);

/**
 * Purpose: Verifies deterministic, idempotent MyISAM reference migrations.
 * Boundaries:
 * - Uses an in-memory executor and repository-owned public schema only.
 */

namespace DichiaroDaMe\Tests\Infrastructure\Database;

use DichiaroDaMe\Infrastructure\Database\Migration;
use DichiaroDaMe\Infrastructure\Database\MigrationLoader;
use DichiaroDaMe\Infrastructure\Database\MigrationRunner;
use DichiaroDaMe\Tests\Support\InMemoryDatabaseExecutor;
use PHPUnit\Framework\TestCase;

final class MigrationRunnerTest extends TestCase
{
    public function testInitialSchemaContainsOnlyMyIsamReferenceTables(): void
    {
        $directory = dirname(__DIR__, 4) . '/database/migrations';
        $migrations = (new MigrationLoader())->load($directory);

        self::assertCount(2, $migrations);
        self::assertCount(2, $migrations[0]->statements());
        self::assertCount(2, $migrations[1]->statements());
        foreach ($migrations as $migration) {
            foreach ($migration->statements() as $statement) {
                if (preg_match('/^CREATE TABLE/i', $statement) === 1) {
                    self::assertMatchesRegularExpression('/ENGINE=MyISAM/i', $statement);
                    self::assertMatchesRegularExpression(
                        '/DEFAULT CHARSET=utf8mb4/i',
                        $statement
                    );
                }
                self::assertDoesNotMatchRegularExpression(
                    '/\bddm_(?:users|sessions|tax_cases|documents|calculations)\b/i',
                    $statement
                );
            }
        }
        self::assertStringContainsString(
            'ddm_exchange_rates',
            implode(' ', $migrations[1]->statements())
        );
        self::assertStringContainsString(
            "'it-2025-pf2026.0.1.0'",
            implode(' ', $migrations[1]->statements())
        );
    }

    public function testRunnerAppliesStatementsOnceAndRecordsChecksum(): void
    {
        $database = new InMemoryDatabaseExecutor();
        $migration = new Migration('001_test', str_repeat('a', 64), [
            'CREATE TABLE first_reference',
            'CREATE TABLE second_reference',
        ]);
        $runner = new MigrationRunner($database);

        self::assertSame(['001_test'], $runner->run([$migration]));
        self::assertSame([], $runner->run([$migration]));
        self::assertSame($migration->statements(), $database->statements);
        self::assertSame(str_repeat('a', 64), $database->versions['001_test']);
    }
}
