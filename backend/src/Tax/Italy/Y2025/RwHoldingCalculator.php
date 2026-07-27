<?php

declare(strict_types=1);

/**
 * Purpose: Calculates traceable RW facts and IVAFE for each documentary holding period.
 * Boundaries:
 * - Uses normalized EUR evidence and never parses brokers or invents valuations.
 */

namespace DichiaroDaMe\Tax\Italy\Y2025;

use DichiaroDaMe\Application\Dto\RwInputParser;
use DichiaroDaMe\Domain\Value\DecimalMath;
use DichiaroDaMe\Tax\Italy\Common\ExplicitRoundingService;

/**
 * @phpstan-import-type RwHolding from RwInputParser
 * @phpstan-type RwRounded array{analytic:string,rounded:string,scale:string,method:string}
 * @phpstan-type RwLineage array{
 *   ruleIds:list<string>,sourceDocumentHash?:string,sourceLocator?:string
 * }
 * @phpstan-type RwRow array{
 *   rowId:string,relationshipId:string,intermediaryGroupId:string,
 *   sourceHoldingIds:list<string>,activityCode:string,category:string,stateCode:string,
 *   ownershipPercent:string,valueCriterion:string,valueCriterionCode:string,
 *   periodStart:string,periodEnd:string,days:string,weightedAverageDays:string,
 *   initialValue:string,finalValue:string,taxBase:string,ivafe:RwRounded,
 *   monitoringOnly:bool,preferentialJurisdiction:bool,lineage:RwLineage
 * }
 */
final class RwHoldingCalculator
{
    /** @var RwDayCountConvention */ private $days;
    /** @var ExplicitRoundingService */ private $rounding;

    public function __construct(
        RwDayCountConvention $days,
        ExplicitRoundingService $rounding
    ) {
        $this->days = $days;
        $this->rounding = $rounding;
    }

    /**
     * @param list<RwHolding> $holdings
     * @return list<RwRow>
     */
    public function calculate(array $holdings): array
    {
        $accountAverages = $this->accountAverages($holdings);
        $rows = [];
        foreach ($holdings as $holding) {
            $rows[] = $this->row($holding, $accountAverages);
        }
        usort($rows, static function (array $left, array $right): int {
            return strcmp((string) $left['rowId'], (string) $right['rowId']);
        });
        return $rows;
    }

    /**
     * @param RwHolding $holding
     * @param array<string,string> $accountAverages
     * @return RwRow
     */
    private function row(array $holding, array $accountAverages): array
    {
        $policy = RwPolicy::category((string) $holding['category']);
        if ($policy === null) {
            throw new \LogicException('Validated RW category must have a policy.');
        }
        $days = $this->days->days(
            (string) $holding['periodStart'],
            (string) $holding['periodEnd'],
            RwPolicy::TAX_YEAR
        );
        $isAccount = $holding['category'] === 'current_account';
        $taxBase = $isAccount
            ? self::amount($holding, 'averageValue')
            : self::amount($holding, 'finalValue');
        $groupAverage = $isAccount
            ? $accountAverages[(string) $holding['intermediaryGroupId']]
            : '0';
        $tax = $this->ivafe($holding, $taxBase, $groupAverage, $days);
        return [
            'rowId' => (string) $holding['holdingId'],
            'relationshipId' => (string) $holding['relationshipId'],
            'intermediaryGroupId' => (string) $holding['intermediaryGroupId'],
            'sourceHoldingIds' => [(string) $holding['holdingId']],
            'activityCode' => $policy['activityCode'],
            'category' => (string) $holding['category'],
            'stateCode' => (string) $holding['stateCode'],
            'ownershipPercent' => (string) $holding['ownershipPercent'],
            'valueCriterion' => (string) $holding['valueCriterion'],
            'valueCriterionCode' => (string) RwPolicy::valueCriterionCode(
                (string) $holding['valueCriterion']
            ),
            'periodStart' => (string) $holding['periodStart'],
            'periodEnd' => (string) $holding['periodEnd'],
            'days' => (string) $days,
            'weightedAverageDays' => (string) $days,
            'initialValue' => self::amount($holding, 'initialValue'),
            'finalValue' => $isAccount ? $groupAverage : self::amount($holding, 'finalValue'),
            'taxBase' => $taxBase,
            'ivafe' => $this->rounding->round($tax, 2, 'half_up'),
            'monitoringOnly' => false,
            'preferentialJurisdiction' => (bool) $holding['preferentialJurisdiction'],
            'lineage' => [
                'ruleIds' => $isAccount
                    ? ['RW-DAYS-001', 'RW-ACCOUNT-001']
                    : ['RW-DAYS-001', 'RW-IVAFE-001'],
                'sourceDocumentHash' => (string) $holding['sourceDocumentHash'],
                'sourceLocator' => (string) $holding['sourceLocator'],
            ],
        ];
    }

    /**
     * @param RwHolding $holding
     */
    private function ivafe(
        array $holding,
        string $taxBase,
        string $groupAverage,
        int $days
    ): string {
        if ($holding['category'] === 'current_account') {
            if (DecimalMath::compare($groupAverage, RwPolicy::ACCOUNT_THRESHOLD) <= 0) {
                return '0';
            }
            $annual = RwPolicy::ACCOUNT_FIXED_TAX;
        } else {
            $annual = DecimalMath::multiply(
                $taxBase,
                (bool) $holding['preferentialJurisdiction']
                    ? RwPolicy::PREFERENTIAL_RATE
                    : RwPolicy::FINANCIAL_RATE
            );
        }
        $ownership = DecimalMath::divide(
            (string) $holding['ownershipPercent'],
            '100',
            12,
            'half_up'
        );
        $owned = DecimalMath::multiply($annual, $ownership);
        return DecimalMath::divide(
            DecimalMath::multiply($owned, (string) $days),
            (string) $this->days->yearDays(RwPolicy::TAX_YEAR),
            12,
            'half_up'
        );
    }

    /**
     * @param list<RwHolding> $holdings
     * @return array<string,string>
     */
    private function accountAverages(array $holdings): array
    {
        $averages = [];
        foreach ($holdings as $holding) {
            if ($holding['category'] !== 'current_account') {
                continue;
            }
            $key = (string) $holding['intermediaryGroupId'];
            $averages[$key] = DecimalMath::add(
                $averages[$key] ?? '0',
                self::amount($holding, 'averageValue')
            );
        }
        ksort($averages, SORT_STRING);
        return $averages;
    }

    /** @param RwHolding $record */
    private static function amount(array $record, string $field): string
    {
        $money = $record[$field] ?? null;
        if (!is_array($money)) {
            throw new \LogicException('Validated RW money must be available.');
        }
        /** @var array{amount:string,currency:string} $money */
        return $money['amount'];
    }
}
