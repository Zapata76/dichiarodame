<?php

declare(strict_types=1);

/**
 * Purpose: Maps only a confirmed available RW scenario to versioned PF-2026 fields.
 * Boundaries:
 * - Does not choose scenarios, calculate IVAFE, reconstruct periods, or change values.
 */

namespace DichiaroDaMe\Forms\RedditiPf2026;

use DichiaroDaMe\Tax\Italy\Common\ExplicitRoundingService;
use DichiaroDaMe\Tax\Italy\Y2025\RwHoldingCalculator;

/**
 * @phpstan-import-type RwRow from RwHoldingCalculator
 * @phpstan-type RwMappableScenario array{
 *   scenarioId:string,available:bool,rows:list<RwRow>
 * }
 */
final class RwFormMapper
{
    public const VERSION = 'redditi-pf-2026.rw.1.0.0';
    /** @var ExplicitRoundingService */ private $rounding;

    public function __construct(ExplicitRoundingService $rounding)
    {
        $this->rounding = $rounding;
    }

    /**
     * @param RwMappableScenario|null $scenario
     * @return array<string,mixed>
     */
    public function map(?array $scenario): array
    {
        $rows = [];
        $total = '0';
        if ($scenario !== null && $scenario['available'] === true) {
            foreach ($scenario['rows'] as $index => $row) {
                $rows[] = $this->row($row, $index + 1);
                $total = \DichiaroDaMe\Domain\Value\DecimalMath::add(
                    $total,
                    (string) $row['ivafe']['analytic']
                );
            }
        }
        return [
            'schemaVersion' => '1.0.0',
            'mappingVersion' => self::VERSION,
            'model' => 'RedditiPf2026',
            'framework' => 'RW',
            'section' => 'RW',
            'scenarioId' => $scenario === null ? null : $scenario['scenarioId'],
            'rows' => $rows,
            'totals' => [
                $this->field('RW6.1', $total, 'totalIvafe'),
            ],
        ];
    }

    /**
     * @param RwRow $row
     * @return array<string,mixed>
     */
    private function row(array $row, int $index): array
    {
        $prefix = 'RW' . (string) $index;
        return [
            'rowId' => $prefix,
            'sourceRowId' => $row['rowId'],
            'sourceHoldingIds' => $row['sourceHoldingIds'],
            'fields' => [
                $this->literal($prefix . '.3', (string) $row['activityCode'], 'activityCode'),
                $this->literal($prefix . '.4', (string) $row['stateCode'], 'stateCode'),
                $this->field($prefix . '.5', (string) $row['ownershipPercent'], 'ownershipPercent'),
                $this->literal(
                    $prefix . '.6',
                    (string) $row['valueCriterionCode'],
                    'valueCriterion'
                ),
                $this->field($prefix . '.7', (string) $row['initialValue'], 'initialValue'),
                $this->field($prefix . '.8', (string) $row['finalValue'], 'finalValue'),
                $this->field($prefix . '.10', (string) $row['days'], 'days'),
                $this->literal(
                    $prefix . '.16',
                    $row['monitoringOnly'] === true ? '1' : '0',
                    'monitoringOnly'
                ),
                $this->literal(
                    $prefix . '.21',
                    $row['preferentialJurisdiction'] === true ? '1' : '0',
                    'preferentialJurisdiction'
                ),
                $this->field(
                    $prefix . '.29',
                    (string) $row['ivafe']['analytic'],
                    'ivafe'
                ),
                $this->field(
                    $prefix . '.30',
                    (string) $row['ivafe']['analytic'],
                    'ivafeDue'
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
            'source' => $source,
        ];
    }

    /** @return array<string,string> */
    private function literal(string $path, string $value, string $source): array
    {
        return [
            'path' => $path,
            'analytic' => $value,
            'rounded' => $value,
            'scale' => 'literal',
            'method' => 'none',
            'source' => $source,
        ];
    }
}
