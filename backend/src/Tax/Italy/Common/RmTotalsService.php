<?php

declare(strict_types=1);

/**
 * Purpose: Aggregates supported RM determinations by category and foreign state.
 * Boundaries:
 * - Control reports remain comparison-only and never overwrite analytic event totals.
 */

namespace DichiaroDaMe\Tax\Italy\Common;

use DichiaroDaMe\Domain\Value\DecimalMath;

final class RmTotalsService
{
    /** @var ExplicitRoundingService */
    private $rounding;

    public function __construct(ExplicitRoundingService $rounding)
    {
        $this->rounding = $rounding;
    }

    /**
     * @param list<array<string,mixed>> $operations
     * @param list<array<string,mixed>> $controls
     * @return array<string,mixed>
     */
    public function aggregate(array $operations, array $controls): array
    {
        $totals = self::zeroAmounts();
        /** @var array<string,array<string,mixed>> $groups */
        $groups = [];
        foreach ($operations as $operation) {
            if (($operation['status'] ?? null) !== 'complete') {
                continue;
            }
            $category = self::string($operation, 'category');
            $stateCode = self::string($operation, 'stateCode');
            $key = $category . '|' . $stateCode;
            if (!isset($groups[$key])) {
                $groups[$key] = [
                    'groupKey' => $key,
                    'category' => $category,
                    'stateCode' => $stateCode,
                    'formLine' => self::string($operation, 'formLine'),
                    'rmTypeCode' => self::nullableString($operation, 'rmTypeCode'),
                    'analyticAmounts' => self::zeroAmounts(),
                    'incomeFingerprints' => [],
                ];
            }
            foreach (array_keys($totals) as $field) {
                $value = self::operationAmount($operation, $field);
                $totals[$field] = DecimalMath::add($totals[$field], $value);
                /** @var array<string,string> $groupAmounts */
                $groupAmounts = $groups[$key]['analyticAmounts'];
                $groupAmounts[$field] = DecimalMath::add($groupAmounts[$field], $value);
                $groups[$key]['analyticAmounts'] = $groupAmounts;
            }
            /** @var list<string> $fingerprints */
            $fingerprints = $groups[$key]['incomeFingerprints'];
            $fingerprints[] = self::string($operation, 'incomeFingerprint');
            sort($fingerprints, SORT_STRING);
            $groups[$key]['incomeFingerprints'] = array_values(array_unique($fingerprints));
        }
        ksort($groups, SORT_STRING);
        $normalizedGroups = [];
        foreach (array_values($groups) as $group) {
            /** @var array<string,string> $amounts */
            $amounts = $group['analyticAmounts'];
            $group['amounts'] = $this->roundAmounts($amounts);
            unset($group['analyticAmounts']);
            $normalizedGroups[] = $group;
        }
        return [
            'amounts' => $this->roundAmounts($totals),
            'groups' => $normalizedGroups,
            'controls' => $this->compareControls($normalizedGroups, $controls),
            'authority' => 'canonical_analytic_events',
        ];
    }

    /** @return array<string,string> */
    private static function zeroAmounts(): array
    {
        return [
            'grossIncome' => '0',
            'foreignWithholding' => '0',
            'substituteTax' => '0',
        ];
    }

    /**
     * @param array<string,string> $amounts
     * @return array<string,array<string,string>>
     */
    private function roundAmounts(array $amounts): array
    {
        $rounded = [];
        foreach ($amounts as $field => $amount) {
            $rounded[$field] = $this->rounding->round($amount, 2, 'half_up');
        }
        return $rounded;
    }

    /**
     * @param list<array<string,mixed>> $groups
     * @param list<array<string,mixed>> $controls
     * @return list<array<string,mixed>>
     */
    private function compareControls(array $groups, array $controls): array
    {
        $analyticByGroup = [];
        foreach ($groups as $group) {
            $amounts = $group['amounts'] ?? null;
            if (!is_array($amounts)) {
                throw new \LogicException('RM group must expose amounts.');
            }
            $gross = $amounts['grossIncome'] ?? null;
            if (!is_array($gross)) {
                throw new \LogicException('RM group must expose gross income.');
            }
            $analyticByGroup[
                self::string($group, 'category') . '|' . self::string($group, 'stateCode')
            ] = self::string($gross, 'analytic');
        }
        $comparisons = [];
        foreach ($controls as $control) {
            $key = self::string($control, 'category')
                . '|' . self::string($control, 'stateCode');
            $analytic = $analyticByGroup[$key] ?? '0';
            $money = $control['amount'] ?? null;
            if (!is_array($money)) {
                throw new \LogicException('Validated RM control must contain money.');
            }
            $controlAmount = self::string($money, 'amount');
            $precision = self::string($control, 'precision');
            $comparable = $precision === 'whole_euro'
                ? $this->rounding->round($analytic, 0, 'half_up')['rounded']
                : $analytic;
            $difference = DecimalMath::subtract($comparable, $controlAmount);
            $comparisons[] = [
                'controlId' => self::string($control, 'controlId'),
                'reportType' => self::string($control, 'reportType'),
                'category' => self::string($control, 'category'),
                'stateCode' => self::string($control, 'stateCode'),
                'authority' => 'control_only',
                'precision' => $precision,
                'analyticAmount' => $analytic,
                'comparableAmount' => $comparable,
                'controlAmount' => $controlAmount,
                'difference' => $difference,
                'status' => DecimalMath::compare($difference, '0') === 0
                    ? 'match'
                    : 'needs_review',
                'roundingExplanation' => $precision === 'whole_euro'
                    ? 'Analytic event total rounded half-up to whole euro for comparison only.'
                    : 'Analytic event total compared at source precision.',
                'sourceDocumentHash' => self::string($control, 'sourceDocumentHash'),
                'sourceLocator' => self::string($control, 'sourceLocator'),
            ];
        }
        return $comparisons;
    }

    /** @param array<string,mixed> $operation */
    private static function operationAmount(array $operation, string $field): string
    {
        $amounts = $operation['analyticAmounts'] ?? null;
        if (!is_array($amounts)) {
            throw new \LogicException('Completed RM operation must expose amounts.');
        }
        return self::string($amounts, $field);
    }

    /** @param array<mixed> $data */
    private static function string(array $data, string $field): string
    {
        $value = $data[$field] ?? null;
        if (!is_string($value)) {
            throw new \LogicException('Validated RM aggregate field must be a string.');
        }
        return $value;
    }

    /** @param array<mixed> $data */
    private static function nullableString(array $data, string $field): ?string
    {
        $value = $data[$field] ?? null;
        if ($value !== null && !is_string($value)) {
            throw new \LogicException('Validated RM aggregate field must be nullable string.');
        }
        return $value;
    }
}
