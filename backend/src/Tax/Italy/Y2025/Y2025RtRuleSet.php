<?php

declare(strict_types=1);

/**
 * Purpose: Supplies the validated 2025/PF-2026 rule release with baseline RT support.
 * Boundaries:
 * - Adds ordinary non-qualified equity only and leaves RM, RW, derivatives, funds, and short sales unavailable.
 */

namespace DichiaroDaMe\Tax\Italy\Y2025;

use DichiaroDaMe\Tax\Italy\Common\RuleSetManifest;

final class Y2025RtRuleSet
{
    public static function manifest(): RuleSetManifest
    {
        return RuleSetManifest::fromArray([
            'schemaVersion' => '1.0.0',
            'taxYear' => RtPolicy::TAX_YEAR,
            'formYear' => RtPolicy::FORM_YEAR,
            'formModel' => 'RedditiPf2026',
            'version' => RtPolicy::RULE_SET_VERSION,
            'status' => 'validated',
            'releasedAt' => null,
            'fallbackPolicy' => [
                'name' => 'previous_official_rate',
                'maximumPreviousDays' => '7',
            ],
            'rules' => self::rules(),
            'sourceCatalog' => self::sources(),
        ]);
    }

    /** @return list<array<string,mixed>> */
    private static function rules(): array
    {
        return [[
            'id' => 'FX-OFFICIAL-001',
            'algorithm' => 'Use an immutable EUR/currency snapshot for the exact '
                . 'economic date or the visible bounded previous-official fallback.',
            'sourceIds' => ['bank-italy-rates-api-v1', 'tuir-art9-comma2'],
            'test' => 'RtCalculationEngineTest::testForeignAmountsUseAcquisitionAndDisposalDates',
        ], [
            'id' => 'RT-SCOPE-001',
            'algorithm' => 'Calculate only explicitly documented ordinary '
                . 'non-qualified equity disposals; block every other classification.',
            'sourceIds' => ['tuir-art67', 'redditi-pf-2026-rt'],
            'test' => 'RtCalculationEngineTest::testUnsupportedInstrumentBlocksOnlyItsDisposal',
        ], [
            'id' => 'RT-BASIS-001',
            'algorithm' => 'For every supported disposal subtract documented '
                . 'historical cost and inherent commissions from proceeds.',
            'sourceIds' => ['tuir-art68', 'redditi-pf-2026-rt'],
            'test' => 'RtCalculationEngineTest::testGoldenMultiLotPartialSaleAndCommissions',
        ], [
            'id' => 'RT-LOTS-001',
            'algorithm' => 'Allocate homogeneous supported equity using '
                . 'newest-acquired-first order at analytic scale twelve.',
            'sourceIds' => ['tuir-art67', 'redditi-pf-2026-rt'],
            'test' => 'RtCalculationEngineTest::testGoldenMultiLotPartialSaleAndCommissions',
        ], [
            'id' => 'RT-LOSSES-001',
            'algorithm' => 'Offset positive Section II-A results only with EUR '
                . 'losses from the previous four years backed by a prior return '
                . 'or intermediary certificate.',
            'sourceIds' => ['tuir-art68', 'redditi-pf-2026-rt'],
            'test' => 'RtCalculationEngineTest::testGoldenMultiLotPartialSaleAndCommissions',
        ], [
            'id' => 'RT-FORM-001',
            'algorithm' => 'Map ordinary-equity totals separately to RT11, RT52, '
                . 'RT71, RT72, RT73, RT74 and RT102 using whole-euro rounding.',
            'sourceIds' => ['redditi-pf-2026-rt'],
            'test' => 'RtFormMapperTest::testMapsAnalyticTotalsWithoutChangingDetermination',
        ]];
    }

    /** @return list<array<string,string>> */
    private static function sources(): array
    {
        return [[
            'id' => 'bank-italy-rates-api-v1',
            'document' => 'Tassi di Cambio REST API versione 1.0',
            'pageOrSection' => 'Pages 1, 3 and 9',
            'url' => 'https://www.bancaditalia.it/compiti/operazioni-cambi/'
                . 'Nuove_Istruzioni_tecnico-operative.pdf',
        ], [
            'id' => 'tuir-art9-comma2',
            'document' => 'DPR 22 dicembre 1986 n. 917 - TUIR',
            'pageOrSection' => 'Article 9, paragraph 2',
            'url' => self::tuirUrl('art9'),
        ], [
            'id' => 'tuir-art67',
            'document' => 'DPR 22 dicembre 1986 n. 917 - TUIR',
            'pageOrSection' => 'Article 67, financial miscellaneous income',
            'url' => self::tuirUrl('art67'),
        ], [
            'id' => 'tuir-art68',
            'document' => 'DPR 22 dicembre 1986 n. 917 - TUIR',
            'pageOrSection' => 'Article 68, taxable basis and inherent costs',
            'url' => self::tuirUrl('art68'),
        ], [
            'id' => 'redditi-pf-2026-rt',
            'document' => 'Redditi PF 2026 - Istruzioni Fascicolo 2',
            'pageOrSection' => 'Quadro RT, pages 31-41; Section II-A and II-B',
            'url' => 'https://infoprecompilata.agenziaentrate.gov.it/portale/quadro-rt',
        ]];
    }

    private static function tuirUrl(string $article): string
    {
        return 'https://www.normattiva.it/uri-res/N2Ls?urn%3Anir%3A'
            . 'presidente.repubblica%3Adecreto%3A1986-12-22%3B917~'
            . $article . '=';
    }

    private function __construct()
    {
    }
}
