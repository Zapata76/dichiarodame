<?php

declare(strict_types=1);

/**
 * Purpose: Verifies database configuration fails closed without a reference DSN.
 * Boundaries:
 * - Never opens a connection or uses real credentials.
 */

namespace DichiaroDaMe\Tests\Infrastructure\Database;

use DichiaroDaMe\Infrastructure\Database\PdoConnectionFactory;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class PdoConnectionFactoryTest extends TestCase
{
    public function testMissingDsnFailsWithoutDisclosingCredentials(): void
    {
        $previous = getenv('DDM_DB_DSN');
        putenv('DDM_DB_DSN');
        try {
            (new PdoConnectionFactory())->fromEnvironment();
            self::fail('Expected missing DSN failure.');
        } catch (RuntimeException $error) {
            self::assertSame('DDM_DB_DSN is required for migrations.', $error->getMessage());
        } finally {
            if (is_string($previous)) {
                putenv('DDM_DB_DSN=' . $previous);
            } else {
                putenv('DDM_DB_DSN');
            }
        }
    }
}
