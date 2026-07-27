<?php

declare(strict_types=1);

/**
 * Purpose: Represents a typed, payload-safe failure in the canonical domain.
 * Responsibilities:
 * - Carry a stable error code and non-sensitive structural context.
 * Boundaries:
 * - Must not include source document contents, filenames, amounts, or infrastructure details.
 */

namespace DichiaroDaMe\Domain\Error;

use RuntimeException;

abstract class DomainError extends RuntimeException
{
    /** @var string */
    private $errorCode;
    /** @var array<string,string> */
    private $safeContext;

    /**
     * @param array<string,string> $safeContext
     */
    public function __construct(string $errorCode, string $message, array $safeContext = [])
    {
        parent::__construct($message);
        $this->errorCode = $errorCode;
        $this->safeContext = $safeContext;
    }

    public function errorCode(): string
    {
        return $this->errorCode;
    }

    /**
     * @return array<string,string>
     */
    public function safeContext(): array
    {
        return $this->safeContext;
    }
}
