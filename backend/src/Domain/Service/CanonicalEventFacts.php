<?php

declare(strict_types=1);

/**
 * Purpose: Exposes validated canonical event facts to pure financial services.
 * Boundaries:
 * - Performs no broker parsing, adjustment application, I/O, or fiscal interpretation.
 */

namespace DichiaroDaMe\Domain\Service;

use DichiaroDaMe\Domain\Model\CanonicalEvent;

final class CanonicalEventFacts
{
    public static function instrumentId(CanonicalEvent $event): ?string
    {
        $value = $event->toArray()['instrumentId'];
        return is_string($value) ? $value : null;
    }

    public static function quantity(CanonicalEvent $event): ?string
    {
        $value = $event->toArray()['quantity'];
        return is_string($value) ? $value : null;
    }

    public static function amount(CanonicalEvent $event): ?string
    {
        $money = $event->toArray()['amount'];
        return is_array($money) && isset($money['amount']) && is_string($money['amount'])
            ? $money['amount']
            : null;
    }

    public static function currency(CanonicalEvent $event): ?string
    {
        $money = $event->toArray()['amount'];
        return is_array($money) && isset($money['currency']) && is_string($money['currency'])
            ? $money['currency']
            : null;
    }

    public static function attribute(CanonicalEvent $event, string $field): ?string
    {
        $attributes = $event->toArray()['attributes'];
        if (!is_array($attributes) || !array_key_exists($field, $attributes)) {
            return null;
        }
        return is_string($attributes[$field]) ? $attributes[$field] : null;
    }

    public static function scopeId(CanonicalEvent $event): string
    {
        $scope = self::attribute($event, 'accountScope');
        return is_string($scope)
            && preg_match('/^[A-Za-z0-9][A-Za-z0-9._:-]{0,127}$/D', $scope) === 1
            ? $scope
            : 'scope.default';
    }

    public static function date(CanonicalEvent $event): string
    {
        return $event->sortDate();
    }

    private function __construct()
    {
    }
}
