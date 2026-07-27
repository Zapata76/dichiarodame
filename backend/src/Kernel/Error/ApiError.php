<?php

declare(strict_types=1);

/**
 * Purpose: Carries a stable, non-sensitive API error code and HTTP status.
 * Boundaries:
 * - Messages must not echo request bodies, filenames, values, or stack traces.
 */

namespace DichiaroDaMe\Kernel\Error;

use RuntimeException;

final class ApiError extends RuntimeException
{
    /** @var string */
    private $errorCode;
    /** @var int */
    private $httpStatus;

    public function __construct(string $errorCode, string $message, int $httpStatus)
    {
        parent::__construct($message);
        $this->errorCode = $errorCode;
        $this->httpStatus = $httpStatus;
    }

    public function errorCode(): string
    {
        return $this->errorCode;
    }

    public function httpStatus(): int
    {
        return $this->httpStatus;
    }
}
