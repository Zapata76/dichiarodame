<?php

declare(strict_types=1);

/**
 * Purpose: Maps completed ordinary-equity RT totals to versioned PF-2026 fields.
 * Boundaries:
 * - Does not calculate economic amounts, inspect events, or alter determinations.
 */

namespace DichiaroDaMe\Forms\RedditiPf2026;

use DichiaroDaMe\Tax\Italy\Common\ExplicitRoundingService;

final class RtFormMapper
{
    public const VERSION = 'redditi-pf-2026.rt.1.0.0';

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
        $amounts = $totals['amounts'] ?? null;
        if (!is_array($amounts)) {
            throw new \LogicException('RT totals must contain analytic amounts.');
        }
        $gain = $this->analytic($amounts, 'resultBeforeLosses');
        $currentLoss = $this->analytic($amounts, 'currentYearLoss');
        return [
            'schemaVersion' => '1.0.0',
            'mappingVersion' => self::VERSION,
            'model' => 'RedditiPf2026',
            'framework' => 'RT',
            'section' => 'II-A/II-B',
            'fields' => [
                $this->field($amounts, 'RT11.1', 'grossProceeds'),
                $this->field($amounts, 'RT11.2', 'formRecognizedCost'),
                $this->valueField('RT52.1', $currentLoss, 'currentYearLoss'),
                $this->valueField(
                    'RT52.2',
                    $gain[0] === '-' ? '0' : $gain,
                    'resultBeforeLosses'
                ),
                $this->field($amounts, 'RT71.3', 'priorLossesApplied'),
                $this->field($amounts, 'RT72', 'taxableResult'),
                $this->field($amounts, 'RT73', 'substituteTax'),
                $this->field($amounts, 'RT74', 'substituteTax'),
                $this->valueField('RT102', $currentLoss, 'currentYearLoss'),
            ],
        ];
    }

    /**
     * @param array<string,mixed> $amounts
     * @return array<string,string>
     */
    private function field(array $amounts, string $path, string $source): array
    {
        return $this->valueField($path, $this->analytic($amounts, $source), $source);
    }

    /** @return array<string,string> */
    private function valueField(string $path, string $value, string $source): array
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

    /** @param array<string,mixed> $amounts */
    private function analytic(array $amounts, string $field): string
    {
        $value = $amounts[$field] ?? null;
        if (!is_array($value) || !isset($value['analytic']) || !is_string($value['analytic'])) {
            throw new \LogicException('RT total must expose an analytic value.');
        }
        return $value['analytic'];
    }
}
