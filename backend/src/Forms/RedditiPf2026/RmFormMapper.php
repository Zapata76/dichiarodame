<?php

declare(strict_types=1);

/**
 * Purpose: Maps completed RM category/state totals to versioned PF-2026 fields.
 * Boundaries:
 * - Does not inspect events, classify income, calculate tax, or alter determinations.
 */

namespace DichiaroDaMe\Forms\RedditiPf2026;

use DichiaroDaMe\Domain\Value\DecimalMath;
use DichiaroDaMe\Tax\Italy\Common\ExplicitRoundingService;

final class RmFormMapper
{
    public const VERSION = 'redditi-pf-2026.rm.1.0.0';

    /** @var ExplicitRoundingService */
    private $rounding;

    public function __construct(ExplicitRoundingService $rounding)
    {
        $this->rounding = $rounding;
    }

    /**
     * @param array<string,mixed> $totals
     * @return array<string,mixed>
     */
    public function map(array $totals): array
    {
        $groups = $totals['groups'] ?? null;
        if (!is_array($groups)) {
            throw new \LogicException('RM totals must contain analytic groups.');
        }
        $rows = [];
        $rm31Index = 1;
        $rm32Gross = '0';
        $rm32Tax = '0';
        $rm32Keys = [];
        foreach ($groups as $group) {
            if (!is_array($group)) {
                throw new \LogicException('RM group must be an object.');
            }
            $line = self::string($group, 'formLine');
            if ($line === 'RM31') {
                $rows[] = $this->rm31Row($group, $rm31Index++);
            } elseif ($line === 'RM32') {
                $rm32Gross = DecimalMath::add(
                    $rm32Gross,
                    $this->analytic($group, 'grossIncome')
                );
                $rm32Tax = DecimalMath::add(
                    $rm32Tax,
                    $this->analytic($group, 'substituteTax')
                );
                $rm32Keys[] = self::string($group, 'groupKey');
            }
        }
        if ($rm32Keys !== []) {
            sort($rm32Keys, SORT_STRING);
            $rows[] = [
                'rowId' => 'RM32',
                'formLine' => 'RM32',
                'typeCode' => null,
                'stateCode' => null,
                'category' => 'foreign_corporate_bond_coupon',
                'ratePercent' => '26',
                'sourceGroupKeys' => $rm32Keys,
                'fields' => [
                    $this->field('RM32.1', $rm32Gross, 'grossIncome'),
                    $this->field('RM32.3', $rm32Tax, 'substituteTax'),
                ],
            ];
        }
        return [
            'schemaVersion' => '1.0.0',
            'mappingVersion' => self::VERSION,
            'model' => 'RedditiPf2026',
            'framework' => 'RM',
            'section' => 'II-A',
            'rows' => $rows,
        ];
    }

    /**
     * @param array<string,mixed> $group
     * @return array<string,mixed>
     */
    private function rm31Row(array $group, int $index): array
    {
        $prefix = 'RM31.' . (string) $index;
        return [
            'rowId' => $prefix,
            'formLine' => 'RM31',
            'typeCode' => self::string($group, 'rmTypeCode'),
            'stateCode' => self::string($group, 'stateCode'),
            'category' => self::string($group, 'category'),
            'ratePercent' => '26',
            'sourceGroupKeys' => [self::string($group, 'groupKey')],
            'fields' => [
                $this->field(
                    $prefix . '.3',
                    $this->analytic($group, 'grossIncome'),
                    'grossIncome'
                ),
                $this->field(
                    $prefix . '.8',
                    $this->analytic($group, 'substituteTax'),
                    'substituteTax'
                ),
            ],
        ];
    }

    /** @return array<string,string> */
    private function field(string $path, string $value, string $source): array
    {
        $rounded = $this->rounding->round($value, 0, 'half_up');
        return [
            'path' => $path,
            'analytic' => $rounded['analytic'],
            'rounded' => $rounded['rounded'],
            'scale' => $rounded['scale'],
            'method' => $rounded['method'],
            'sourceTotal' => $source,
        ];
    }

    /** @param array<string,mixed> $group */
    private function analytic(array $group, string $field): string
    {
        $amounts = $group['amounts'] ?? null;
        if (!is_array($amounts)) {
            throw new \LogicException('RM group must expose rounded amounts.');
        }
        $amount = $amounts[$field] ?? null;
        if (!is_array($amount)) {
            throw new \LogicException('RM group amount must be an object.');
        }
        return self::string($amount, 'analytic');
    }

    /** @param array<mixed> $data */
    private static function string(array $data, string $field): string
    {
        $value = $data[$field] ?? null;
        if (!is_string($value)) {
            throw new \LogicException('Validated RM mapping field must be a string.');
        }
        return $value;
    }
}
