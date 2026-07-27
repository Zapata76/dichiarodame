<?php

declare(strict_types=1);

/**
 * Purpose: Builds independent analytical, homogeneous, and evidenced unitary RW scenarios.
 * Boundaries:
 * - Does not select a scenario or map form fields.
 */

namespace DichiaroDaMe\Tax\Italy\Y2025;

use DichiaroDaMe\Application\Dto\RwInputParser;
use DichiaroDaMe\Domain\Value\DecimalMath;
use DichiaroDaMe\Tax\Italy\Common\ExplicitRoundingService;

/**
 * @phpstan-import-type RwRelationship from RwInputParser
 * @phpstan-import-type RwRow from RwHoldingCalculator
 * @phpstan-type RwSummary array{
 *   rowCount:string,initialValue:string,finalValue:string,
 *   ivafe:array{analytic:string,rounded:string,scale:string,method:string}
 * }
 * @phpstan-type RwScenario array{
 *   scenarioId:string,label:string,available:bool,rows:list<RwRow>,
 *   summary:RwSummary,blockers:list<array{code:string,reference:string}>
 * }
 * @phpstan-type RwAggregate array{
 *   rowId:string,relationshipId:string,intermediaryGroupId:string,
 *   sourceHoldingIds:list<string>,activityCode:string,category:string,stateCode:string,
 *   ownershipPercent:string,valueCriterion:string,valueCriterionCode:string,
 *   periodStart:string,periodEnd:string,days:string,weightedAverageDays:string,
 *   initialValue:string,finalValue:string,taxBase:string,
 *   ivafe:array{analytic:string,rounded:string,scale:string,method:string},
 *   monitoringOnly:bool,preferentialJurisdiction:bool,
 *   lineage:array{ruleIds:list<string>,sourceDocumentHash?:string,sourceLocator?:string},
 *   weight:string,weightedDays:string
 * }
 */
final class RwScenarioService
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
     * @param list<RwRow> $analyticRows
     * @param list<RwRelationship> $relationships
     * @return list<RwScenario>
     */
    public function scenarios(array $analyticRows, array $relationships): array
    {
        return [
            $this->scenario('scenario.rw.analytical', 'Analytical holdings', $analyticRows, true),
            $this->scenario(
                'scenario.rw.homogeneous',
                'Homogeneous code/state aggregation',
                $this->aggregate($analyticRows),
                true
            ),
            $this->unitary($analyticRows, $relationships),
        ];
    }

    /**
     * @param list<RwRow> $rows
     * @return list<RwRow>
     */
    private function aggregate(array $rows): array
    {
        /** @var array<string,RwAggregate> $groups */
        $groups = [];
        foreach ($rows as $row) {
            $parts = [
                (string) $row['activityCode'],
                (string) $row['stateCode'],
                (string) $row['valueCriterionCode'],
                $row['preferentialJurisdiction'] === true ? '1' : '0',
            ];
            if ($row['category'] === 'current_account') {
                $parts[] = $row['intermediaryGroupId'];
            }
            $key = implode('|', $parts);
            if (!isset($groups[$key])) {
                $groups[$key] = $this->emptyGroup($key, $row);
            }
            $groups[$key] = $this->addToGroup($groups[$key], $row);
        }
        ksort($groups, SORT_STRING);
        return array_values(array_map(function (array $group): array {
            $weighted = DecimalMath::compare($group['weight'], '0') === 0
                ? '0'
                : DecimalMath::divide($group['weightedDays'], $group['weight'], 0, 'half_up');
            unset($group['weight'], $group['weightedDays']);
            $group['weightedAverageDays'] = $weighted;
            $group['days'] = $weighted;
            $group['ivafe'] = $this->rounding->round(
                $group['ivafe']['analytic'],
                2,
                'half_up'
            );
            return $group;
        }, $groups));
    }

    /**
     * @param list<RwRow> $rows
     * @param list<RwRelationship> $relationships
     * @return RwScenario
     */
    private function unitary(array $rows, array $relationships): array
    {
        if ($relationships === []) {
            $scenario = $this->scenario(
                'scenario.rw.unitary',
                'Unitary financial relationship',
                [],
                false
            );
            $scenario['blockers'] = [[
                'code' => 'RW_UNITARY_RELATIONSHIP_EVIDENCE_REQUIRED',
                'reference' => 'relationshipValuations',
            ]];
            return $scenario;
        }
        $byRelationship = [];
        foreach ($rows as $row) {
            $byRelationship[(string) $row['relationshipId']][] = $row;
        }
        $unitary = [];
        foreach ($relationships as $relationship) {
            $relationshipId = (string) $relationship['relationshipId'];
            $sourceRows = $byRelationship[$relationshipId] ?? [];
            $unitary[] = $this->relationshipRow($relationship, $sourceRows);
        }
        return $this->scenario(
            'scenario.rw.unitary',
            'Unitary financial relationship',
            $unitary,
            true
        );
    }

    /**
     * @param RwRelationship $relationship
     * @param list<RwRow> $sourceRows
     * @return RwRow
     */
    private function relationshipRow(array $relationship, array $sourceRows): array
    {
        $days = $this->days->days(
            (string) $relationship['periodStart'],
            (string) $relationship['periodEnd'],
            RwPolicy::TAX_YEAR
        );
        $ivafe = '0';
        $holdingIds = [];
        foreach ($sourceRows as $row) {
            $ivafe = DecimalMath::add($ivafe, (string) $row['ivafe']['analytic']);
            $holdingIds = array_merge($holdingIds, $row['sourceHoldingIds']);
        }
        sort($holdingIds, SORT_STRING);
        return [
            'rowId' => 'relationship.' . (string) $relationship['relationshipId'],
            'relationshipId' => (string) $relationship['relationshipId'],
            'intermediaryGroupId' => 'relationship',
            'sourceHoldingIds' => $holdingIds,
            'activityCode' => '20',
            'category' => 'foreign_financial_relationship',
            'stateCode' => (string) $relationship['stateCode'],
            'ownershipPercent' => (string) $relationship['ownershipPercent'],
            'valueCriterion' => (string) $relationship['valueCriterion'],
            'valueCriterionCode' => (string) RwPolicy::valueCriterionCode(
                (string) $relationship['valueCriterion']
            ),
            'periodStart' => (string) $relationship['periodStart'],
            'periodEnd' => (string) $relationship['periodEnd'],
            'days' => (string) $days,
            'weightedAverageDays' => (string) $days,
            'initialValue' => self::amount($relationship, 'initialValue'),
            'finalValue' => self::amount($relationship, 'finalValue'),
            'taxBase' => self::amount($relationship, 'finalValue'),
            'ivafe' => $this->rounding->round($ivafe, 2, 'half_up'),
            'monitoringOnly' => false,
            'preferentialJurisdiction' => (bool) $relationship['preferentialJurisdiction'],
            'lineage' => [
                'ruleIds' => ['RW-UNITARY-001'],
                'sourceDocumentHash' => (string) $relationship['sourceDocumentHash'],
                'sourceLocator' => (string) $relationship['sourceLocator'],
            ],
        ];
    }

    /**
     * @param list<RwRow> $rows
     * @return RwScenario
     */
    private function scenario(string $id, string $label, array $rows, bool $available): array
    {
        $initial = '0';
        $final = '0';
        $ivafe = '0';
        foreach ($rows as $row) {
            $initial = DecimalMath::add($initial, (string) $row['initialValue']);
            $final = DecimalMath::add($final, (string) $row['finalValue']);
            $ivafe = DecimalMath::add($ivafe, (string) $row['ivafe']['analytic']);
        }
        return [
            'scenarioId' => $id,
            'label' => $label,
            'available' => $available,
            'rows' => $rows,
            'summary' => [
                'rowCount' => (string) count($rows),
                'initialValue' => $initial,
                'finalValue' => $final,
                'ivafe' => $this->rounding->round($ivafe, 2, 'half_up'),
            ],
            'blockers' => [],
        ];
    }

    /**
     * @param RwRow $row
     * @return RwAggregate
     */
    private function emptyGroup(string $key, array $row): array
    {
        $copy = $row;
        $copy['rowId'] = 'aggregate.' . hash('sha256', $key);
        $copy['relationshipId'] = 'aggregate';
        $copy['sourceHoldingIds'] = [];
        $copy['initialValue'] = '0';
        $copy['finalValue'] = '0';
        $copy['taxBase'] = '0';
        $copy['ivafe'] = $this->rounding->round('0', 2, 'half_up');
        $copy['weight'] = '0';
        $copy['weightedDays'] = '0';
        $copy['lineage'] = ['ruleIds' => ['RW-AGGREGATE-001']];
        return $copy;
    }

    /**
     * @param RwAggregate $group
     * @param RwRow $row
     * @return RwAggregate
     */
    private function addToGroup(array $group, array $row): array
    {
        $group['sourceHoldingIds'] = array_values(array_unique(array_merge(
            $group['sourceHoldingIds'],
            $row['sourceHoldingIds']
        )));
        sort($group['sourceHoldingIds'], SORT_STRING);
        foreach (['initialValue', 'taxBase'] as $field) {
            $group[$field] = DecimalMath::add((string) $group[$field], (string) $row[$field]);
        }
        if ($row['category'] !== 'current_account') {
            $group['finalValue'] = DecimalMath::add(
                (string) $group['finalValue'],
                (string) $row['finalValue']
            );
        } elseif ($group['finalValue'] === '0') {
            $group['finalValue'] = $row['finalValue'];
        }
        $group['ivafe']['analytic'] = DecimalMath::add(
            (string) $group['ivafe']['analytic'],
            (string) $row['ivafe']['analytic']
        );
        $group['weight'] = DecimalMath::add((string) $group['weight'], (string) $row['taxBase']);
        $group['weightedDays'] = DecimalMath::add(
            (string) $group['weightedDays'],
            DecimalMath::multiply((string) $row['taxBase'], (string) $row['days'])
        );
        return $group;
    }

    /** @param RwRelationship $record */
    private static function amount(array $record, string $field): string
    {
        $money = $record[$field];
        if (!is_array($money)) {
            throw new \LogicException('Validated RW relationship money must be available.');
        }
        return $money['amount'];
    }
}
