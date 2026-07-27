<?php

declare(strict_types=1);

/**
 * Purpose: Provides immutable array serialization for validated canonical records.
 * Boundaries:
 * - Subclasses must validate and normalize data before construction.
 */

namespace DichiaroDaMe\Domain\Model;

use JsonSerializable;

abstract class ArrayDomainRecord implements JsonSerializable
{
    /** @var array<string,mixed> */
    private $data;

    /**
     * @param array<string,mixed> $data
     */
    final protected function __construct(array $data)
    {
        $this->data = $data;
    }

    /**
     * @return array<string,mixed>
     */
    final public function jsonSerialize(): array
    {
        return $this->data;
    }

    /**
     * @return array<string,mixed>
     */
    final public function toArray(): array
    {
        return $this->data;
    }

    /**
     * @return mixed
     */
    final protected function value(string $key)
    {
        return $this->data[$key];
    }
}
