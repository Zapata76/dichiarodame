<?php

declare(strict_types=1);

/**
 * Purpose: Exposes immutable build metadata shared by bootstrap diagnostics.
 * Responsibilities:
 * - Identify the Community Local edition and current application version.
 * - Declare the required PHP compatibility floor.
 * Boundaries:
 * - Must not inspect requests, filesystem state, or user data.
 */

namespace DichiaroDaMe\Support;

final class BuildInfo
{
    public const EDITION = 'community-local';
    public const VERSION = '0.1.0-alpha.0';
    public const PHP_FLOOR = '7.4.33';

    /**
     * @return array{edition:string,version:string,phpFloor:string}
     */
    public static function asArray(): array
    {
        return [
            'edition' => self::EDITION,
            'version' => self::VERSION,
            'phpFloor' => self::PHP_FLOOR,
        ];
    }

    private function __construct()
    {
    }
}
