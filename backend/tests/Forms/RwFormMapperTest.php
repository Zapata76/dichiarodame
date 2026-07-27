<?php

declare(strict_types=1);

/**
 * Purpose: Verifies versioned PF-2026 RW mapping is inert and selection-gated.
 * Boundaries:
 * - Uses synthetic scenario rows and performs no tax calculation or scenario choice.
 */

namespace DichiaroDaMe\Tests\Forms;

use DichiaroDaMe\Forms\RedditiPf2026\RwFormMapper;
use DichiaroDaMe\Tax\Italy\Common\ExplicitRoundingService;
use PHPUnit\Framework\TestCase;

final class RwFormMapperTest extends TestCase
{
    public function testMapsConfirmedScenarioOnly(): void
    {
        $scenario = [
            'scenarioId' => 'scenario.rw.analytical',
            'available' => true,
            'rows' => [[
                'rowId' => 'holding.synthetic.1',
                'relationshipId' => 'relationship.synthetic.1',
                'intermediaryGroupId' => 'intermediary.synthetic.1',
                'sourceHoldingIds' => ['holding.synthetic.1'],
                'activityCode' => '2',
                'category' => 'listed_equity',
                'stateCode' => '069',
                'ownershipPercent' => '100',
                'valueCriterion' => 'market_value',
                'valueCriterionCode' => '1',
                'periodStart' => '2025-01-01',
                'periodEnd' => '2025-12-31',
                'days' => '365',
                'weightedAverageDays' => '365',
                'initialValue' => '1000.4',
                'finalValue' => '1200.6',
                'taxBase' => '1200.6',
                'monitoringOnly' => false,
                'preferentialJurisdiction' => false,
                'ivafe' => [
                    'analytic' => '2.4012',
                    'rounded' => '2.4',
                    'scale' => '2',
                    'method' => 'half_up',
                ],
                'lineage' => ['ruleIds' => ['RW-IVAFE-001']],
            ]],
        ];
        $before = serialize($scenario);
        $mapper = new RwFormMapper(new ExplicitRoundingService());

        $mapping = $mapper->map($scenario);
        /** @var array{
         *   mappingVersion:string,
         *   rows:list<array{fields:list<array{rounded:string}>}>
         * } $mapping
         */

        self::assertSame(RwFormMapper::VERSION, $mapping['mappingVersion']);
        self::assertCount(1, $mapping['rows']);
        self::assertSame('2', $mapping['rows'][0]['fields'][0]['rounded']);
        self::assertSame('1201', $mapping['rows'][0]['fields'][5]['rounded']);
        self::assertSame($before, serialize($scenario));
        self::assertSame([], $mapper->map(null)['rows']);
    }
}
