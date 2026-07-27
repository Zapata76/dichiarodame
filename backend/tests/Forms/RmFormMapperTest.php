<?php

declare(strict_types=1);

/**
 * Purpose: Verifies versioned PF-2026 RM31/RM32 mapping remains economically inert.
 * Boundaries:
 * - Uses synthetic aggregates and performs no classification, tax calculation, or I/O.
 */

namespace DichiaroDaMe\Tests\Forms;

use DichiaroDaMe\Forms\RedditiPf2026\RmFormMapper;
use DichiaroDaMe\Tax\Italy\Common\ExplicitRoundingService;
use PHPUnit\Framework\TestCase;

final class RmFormMapperTest extends TestCase
{
    public function testMapsRm31AndAggregatedRm32Rows(): void
    {
        $totals = ['groups' => [
            $this->group(
                'foreign_dividend_non_qualified|069',
                'foreign_dividend_non_qualified',
                '069',
                'RM31',
                'H',
                '100.49',
                '26.1274'
            ),
            $this->group(
                'foreign_corporate_bond_coupon|001',
                'foreign_corporate_bond_coupon',
                '001',
                'RM32',
                null,
                '10.4',
                '2.704'
            ),
            $this->group(
                'foreign_corporate_bond_coupon|069',
                'foreign_corporate_bond_coupon',
                '069',
                'RM32',
                null,
                '20.4',
                '5.304'
            ),
        ]];
        $before = serialize($totals);

        $mapping = (new RmFormMapper(new ExplicitRoundingService()))->map($totals);

        self::assertSame(RmFormMapper::VERSION, $mapping['mappingVersion']);
        self::assertIsArray($mapping['rows']);
        self::assertCount(2, $mapping['rows']);
        self::assertIsArray($mapping['rows'][0]);
        self::assertSame('H', $mapping['rows'][0]['typeCode']);
        self::assertSame('100', $mapping['rows'][0]['fields'][0]['rounded']);
        self::assertIsArray($mapping['rows'][1]);
        self::assertSame('RM32', $mapping['rows'][1]['rowId']);
        self::assertSame('31', $mapping['rows'][1]['fields'][0]['rounded']);
        self::assertSame($before, serialize($totals));
    }

    /**
     * @return array<string,mixed>
     */
    private function group(
        string $key,
        string $category,
        string $state,
        string $line,
        ?string $type,
        string $gross,
        string $tax
    ): array {
        return [
            'groupKey' => $key,
            'category' => $category,
            'stateCode' => $state,
            'formLine' => $line,
            'rmTypeCode' => $type,
            'incomeFingerprints' => [str_repeat('a', 64)],
            'amounts' => [
                'grossIncome' => $this->amount($gross),
                'foreignWithholding' => $this->amount('0'),
                'substituteTax' => $this->amount($tax),
            ],
        ];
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
