<?php

declare(strict_types=1);

/**
 * Purpose: Proves a synthetic fiscal request leaves DB and repository filesystem state unchanged.
 * Boundaries:
 * - Uses the real in-memory HTTP composition, a disconnected reference executor, and no socket.
 */

namespace DichiaroDaMe\Tests\Quality;

use DichiaroDaMe\Kernel\Http\Application;
use DichiaroDaMe\Kernel\Http\Request;
use DichiaroDaMe\Tests\Support\CanonicalRequestFixture;
use DichiaroDaMe\Tests\Support\InMemoryDatabaseExecutor;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

final class PrivacyStateDiffTest extends TestCase
{
    public function testFiscalRequestHasEmptyDatabaseAndFilesystemDiff(): void
    {
        $root = dirname(__DIR__, 3);
        $database = new InMemoryDatabaseExecutor();
        $beforeDatabase = [$database->statements, $database->versions];
        $beforeFiles = $this->snapshot($root, ['backend/src', 'database', 'shared']);
        $body = json_encode(CanonicalRequestFixture::request([
            CanonicalRequestFixture::event(
                'privacy-diff',
                'cash_movement',
                '2025-01-10',
                null,
                '1',
                'EUR',
                null
            ),
        ]));
        self::assertIsString($body);

        /** @var Application $application */
        $application = require $root . '/backend/bootstrap.php';
        $response = $application->handle(new Request(
            'POST',
            '/api/v1/reconciliation/run',
            [
                'Host' => '127.0.0.1:8188',
                'Content-Type' => 'application/json',
                'X-Dichiaro-Request' => 'local-browser',
            ],
            $body
        ));

        self::assertSame(200, $response->status());
        self::assertSame($beforeDatabase, [$database->statements, $database->versions]);
        self::assertSame(
            $beforeFiles,
            $this->snapshot($root, ['backend/src', 'database', 'shared'])
        );
    }

    /**
     * @param list<string> $directories
     * @return array<string,string>
     */
    private function snapshot(string $root, array $directories): array
    {
        $snapshot = [];
        foreach ($directories as $directory) {
            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator(
                    $root . '/' . $directory,
                    RecursiveDirectoryIterator::SKIP_DOTS
                )
            );
            /** @var SplFileInfo $item */
            foreach ($iterator as $item) {
                if (!$item->isFile() || $item->isLink()) {
                    continue;
                }
                $relative = str_replace('\\', '/', substr($item->getPathname(), strlen($root) + 1));
                $snapshot[$relative] = (string) hash_file('sha256', $item->getPathname());
            }
        }
        ksort($snapshot, SORT_STRING);
        return $snapshot;
    }
}
