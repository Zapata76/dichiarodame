<?php

declare(strict_types=1);

/**
 * Purpose: Aggregates supported RT operations and applies documented prior losses.
 * Boundaries:
 * - Does not inspect events, resolve lots/rates, map form rows, or perform I/O.
 */

namespace DichiaroDaMe\Tax\Italy\Common;

use DichiaroDaMe\Domain\Error\InvalidDomainValue;
use DichiaroDaMe\Domain\Value\DecimalMath;
use DichiaroDaMe\Tax\Italy\Y2025\RtPolicy;

final class RtTotalsService
{
    /** @var ExplicitRoundingService */
    private $rounding;

    public function __construct(ExplicitRoundingService $rounding)
    {
        $this->rounding = $rounding;
    }

    /**
     * @param list<array<string,mixed>> $operations
     * @param list<array<string,mixed>> $priorLosses
     * @return array<string,mixed>
     */
    public function aggregate(array $operations, array $priorLosses): array
    {
        $analytic = [
            'grossProceeds' => '0',
            'accessoryCosts' => '0',
            'netProceeds' => '0',
            'historicalCost' => '0',
            'resultBeforeLosses' => '0',
        ];
        foreach ($operations as $operation) {
            if (($operation['status'] ?? null) !== 'complete') {
                continue;
            }
            foreach (array_keys($analytic) as $field) {
                $analytic[$field] = DecimalMath::add(
                    $analytic[$field],
                    self::amount($operation, $field)
                );
            }
        }
        list($available, $applications) = $this->eligibleLosses($priorLosses);
        $positive = DecimalMath::compare($analytic['resultBeforeLosses'], '0') > 0
            ? $analytic['resultBeforeLosses']
            : '0';
        $applied = DecimalMath::minimum($positive, $available);
        $applications = $this->allocateApplications($applications, $applied);
        $taxable = DecimalMath::subtract($positive, $applied);
        $tax = DecimalMath::multiply($taxable, RtPolicy::TAX_RATE);
        $recognizedCost = DecimalMath::add(
            $analytic['historicalCost'],
            $analytic['accessoryCosts']
        );
        $currentLoss = DecimalMath::compare($analytic['resultBeforeLosses'], '0') < 0
            ? DecimalMath::absolute($analytic['resultBeforeLosses'])
            : '0';
        $analytic += [
            'priorLossesAvailable' => $available,
            'priorLossesApplied' => $applied,
            'taxableResult' => $taxable,
            'substituteTax' => $tax,
            'currentYearLoss' => $currentLoss,
            'priorLossesRemaining' => DecimalMath::subtract($available, $applied),
            'formRecognizedCost' => $recognizedCost,
        ];
        $totals = [];
        foreach ($analytic as $field => $value) {
            $totals[$field] = $this->rounding->round($value, 2, 'half_up');
        }
        return ['amounts' => $totals, 'lossApplications' => $applications];
    }

    /**
     * @param list<array<string,mixed>> $losses
     * @return array{string,list<array<string,mixed>>}
     */
    private function eligibleLosses(array $losses): array
    {
        usort($losses, static function (array $left, array $right): int {
            return strcmp(
                self::string($left, 'taxYear') . '|' . self::string($left, 'lossId'),
                self::string($right, 'taxYear') . '|' . self::string($right, 'lossId')
            );
        });
        $available = '0';
        foreach ($losses as &$loss) {
            $money = $loss['amount'] ?? null;
            $year = (int) self::string($loss, 'taxYear');
            if (
                !is_array($money)
                || self::string($money, 'currency') !== 'EUR'
                || $year < 2021
                || $year > 2024
                || DecimalMath::compare(self::string($money, 'amount'), '0') <= 0
            ) {
                throw new InvalidDomainValue(
                    'priorLosses',
                    'positive EUR losses from tax years 2021 through 2024'
                );
            }
            $loss['available'] = self::string($money, 'amount');
            $loss['applied'] = '0';
            $available = DecimalMath::add($available, $loss['available']);
        }
        unset($loss);
        return [$available, $losses];
    }

    /**
     * @param list<array<string,mixed>> $losses
     * @return list<array<string,mixed>>
     */
    private function allocateApplications(array $losses, string $amount): array
    {
        $remaining = $amount;
        foreach ($losses as &$loss) {
            $applied = DecimalMath::minimum(self::string($loss, 'available'), $remaining);
            $loss['applied'] = $applied;
            $remaining = DecimalMath::subtract($remaining, $applied);
        }
        unset($loss);
        return $losses;
    }

    /** @param array<string,mixed> $operation */
    private static function amount(array $operation, string $field): string
    {
        $amounts = $operation['analyticAmounts'] ?? null;
        return is_array($amounts) ? self::string($amounts, $field) : '0';
    }

    /** @param array<mixed> $data */
    private static function string(array $data, string $field): string
    {
        $value = $data[$field] ?? null;
        if (!is_string($value)) {
            throw new \LogicException('Validated RT aggregate field must be a string.');
        }
        return $value;
    }
}
