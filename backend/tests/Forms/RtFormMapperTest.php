<?php

declare(strict_types=1);

/**
 * Purpose: Verifies that PF-2026 RT mapping is versioned and economically inert.
 * Boundaries:
 * - Uses synthetic aggregate values and performs no tax calculation or I/O.
 */

namespace DichiaroDaMe\Tests\Forms;

use DichiaroDaMe\Forms\RedditiPf2026\RtFormMapper;
use DichiaroDaMe\Tax\Italy\Common\ExplicitRoundingService;
use PHPUnit\Framework\TestCase;

final class RtFormMapperTest extends TestCase
{
    public function testMapsAnalyticTotalsWithoutChangingDetermination(): void
    {
        $totals = ['amounts' => [
            'grossProceeds' => $this->amount('100.49'),
            'formRecognizedCost' => $this->amount('40.5'),
            'resultBeforeLosses' => $this->amount('59.99'),
            'currentYearLoss' => $this->amount('0'),
            'priorLossesApplied' => $this->amount('10'),
            'taxableResult' => $this->amount('49.99'),
            'substituteTax' => $this->amount('12.9974'),
        ]];
        $before = serialize($totals);

        $mapping = (new RtFormMapper(new ExplicitRoundingService()))->map($totals);
        self::assertIsArray($mapping['fields']);
        /** @var list<array<string,string>> $fields */
        $fields = $mapping['fields'];

        self::assertSame(RtFormMapper::VERSION, $mapping['mappingVersion']);
        self::assertSame('RedditiPf2026', $mapping['model']);
        self::assertSame('100', $fields[0]['rounded']);
        self::assertSame('13', $fields[6]['rounded']);
        self::assertSame($before, serialize($totals));
    }

    /** @return array<string,string> */
    private function amount(string $value): array
    {
        return [
            'analytic' => $value,
            'rounded' => $value,
            'scale' => '2',
            'method' => 'half_up',
        ];
    }
}
