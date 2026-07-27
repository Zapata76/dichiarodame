<?php

declare(strict_types=1);

/**
 * Purpose: Produces stable UTF-8 JSON for fingerprints and cross-runtime contracts.
 * Responsibilities:
 * - Recursively sort object keys while preserving array order.
 * Boundaries:
 * - Accepts already-normalized domain data and performs no numeric coercion.
 */

namespace DichiaroDaMe\Domain\Serialization;

final class CanonicalJson
{
    /**
     * @param mixed $value
     */
    public static function encode($value): string
    {
        return json_encode(
            self::normalize($value),
            JSON_UNESCAPED_SLASHES
                | JSON_UNESCAPED_UNICODE
                | JSON_UNESCAPED_LINE_TERMINATORS
                | JSON_THROW_ON_ERROR
        );
    }

    /**
     * @param mixed $value
     * @return mixed
     */
    private static function normalize($value)
    {
        if (!is_array($value)) {
            return $value;
        }
        if (self::isList($value)) {
            return array_map([self::class, 'normalize'], $value);
        }
        ksort($value, SORT_STRING);
        foreach ($value as $key => $item) {
            $value[$key] = self::normalize($item);
        }
        return $value;
    }

    /**
     * @param array<mixed> $value
     */
    private static function isList(array $value): bool
    {
        if ($value === []) {
            return true;
        }
        return array_keys($value) === range(0, count($value) - 1);
    }
}
