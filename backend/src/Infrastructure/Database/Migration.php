<?php

declare(strict_types=1);

/**
 * Purpose: Represents one immutable, checksummed public-reference schema migration.
 * Boundaries:
 * - Statements must not create personal, document, event, case, or result tables.
 */

namespace DichiaroDaMe\Infrastructure\Database;

final class Migration
{
    /** @var string */
    private $version;
    /** @var string */
    private $checksum;
    /** @var list<string> */
    private $statements;

    /**
     * @param list<string> $statements
     */
    public function __construct(string $version, string $checksum, array $statements)
    {
        $this->version = $version;
        $this->checksum = $checksum;
        $this->statements = $statements;
    }

    public function version(): string
    {
        return $this->version;
    }

    public function checksum(): string
    {
        return $this->checksum;
    }

    /**
     * @return list<string>
     */
    public function statements(): array
    {
        return $this->statements;
    }
}
