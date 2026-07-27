<?php

declare(strict_types=1);

/**
 * Purpose: Verifies immutable build metadata used by local runtime diagnostics.
 * Boundaries:
 * - Contains no personal, broker, or fiscal fixture data.
 */

namespace DichiaroDaMe\Tests\Support;

use DichiaroDaMe\Support\BuildInfo;
use PHPUnit\Framework\TestCase;

final class BuildInfoTest extends TestCase
{
    public function testDeclaresCommunityLocalEditionAndPhpFloor(): void
    {
        self::assertSame('community-local', BuildInfo::EDITION);
        self::assertSame('7.4.33', BuildInfo::PHP_FLOOR);
        self::assertMatchesRegularExpression('/^\d+\.\d+\.\d+/', BuildInfo::VERSION);
        self::assertSame(
            [
                'edition' => 'community-local',
                'version' => BuildInfo::VERSION,
                'phpFloor' => '7.4.33',
            ],
            BuildInfo::asArray()
        );
    }
}
