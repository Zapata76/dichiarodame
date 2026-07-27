<?php

declare(strict_types=1);

/**
 * Purpose: Validates scoped quantity and cash balance rows with canonical strings.
 * Boundaries:
 * - Scope IDs partition local facts and never represent an owner or authenticated account.
 */

namespace DichiaroDaMe\Application\Dto;

use DichiaroDaMe\Domain\Error\InvalidDomainValue;
use DichiaroDaMe\Domain\Model\RecordFields;
use DichiaroDaMe\Domain\Value\Currency;
use DichiaroDaMe\Domain\Value\Decimal;
use DichiaroDaMe\Domain\Value\Quantity;

final class BalanceInput
{
    /**
     * @param mixed $rows
     * @return list<array{scopeId:string,instrumentId:string,quantity:string}>
     */
    public static function quantities($rows, string $field): array
    {
        $items = self::list($rows, $field);
        $result = [];
        $seen = [];
        foreach ($items as $row) {
            RecordFields::exact($row, ['scopeId', 'instrumentId', 'quantity']);
            $normalized = [
                'scopeId' => RecordFields::identifier(
                    RecordFields::string($row, 'scopeId'),
                    'scopeId'
                ),
                'instrumentId' => RecordFields::identifier(
                    RecordFields::string($row, 'instrumentId'),
                    'instrumentId'
                ),
                'quantity' => (string) Quantity::fromString(
                    RecordFields::string($row, 'quantity')
                ),
            ];
            $key = $normalized['scopeId'] . "\x1F" . $normalized['instrumentId'];
            if (isset($seen[$key])) {
                throw new InvalidDomainValue($field, 'unique scope and instrument rows');
            }
            $seen[$key] = true;
            $result[] = $normalized;
        }
        return $result;
    }

    /**
     * @param mixed $rows
     * @return list<array{scopeId:string,currency:string,amount:string}>
     */
    public static function cash($rows, string $field): array
    {
        $items = self::list($rows, $field);
        $result = [];
        $seen = [];
        foreach ($items as $row) {
            RecordFields::exact($row, ['scopeId', 'currency', 'amount']);
            $normalized = [
                'scopeId' => RecordFields::identifier(
                    RecordFields::string($row, 'scopeId'),
                    'scopeId'
                ),
                'currency' => (string) Currency::fromString(
                    RecordFields::string($row, 'currency')
                ),
                'amount' => (string) Decimal::fromString(
                    RecordFields::string($row, 'amount')
                ),
            ];
            $key = $normalized['scopeId'] . "\x1F" . $normalized['currency'];
            if (isset($seen[$key])) {
                throw new InvalidDomainValue($field, 'unique scope and currency rows');
            }
            $seen[$key] = true;
            $result[] = $normalized;
        }
        return $result;
    }

    /**
     * @param mixed $rows
     * @return list<array<string,mixed>>
     */
    private static function list($rows, string $field): array
    {
        if (!is_array($rows) || array_values($rows) !== $rows || count($rows) > 10000) {
            throw new InvalidDomainValue($field, 'list with at most ten thousand rows');
        }
        foreach ($rows as $row) {
            if (!is_array($row)) {
                throw new InvalidDomainValue($field, 'list of balance objects');
            }
        }
        /** @var list<array<string,mixed>> $rows */
        return $rows;
    }

    private function __construct()
    {
    }
}
