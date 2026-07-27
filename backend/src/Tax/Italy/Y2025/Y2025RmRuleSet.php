<?php

declare(strict_types=1);

/**
 * Purpose: Supplies the validated 2025/PF-2026 release with documented RM support.
 * Boundaries:
 * - Supports only foreign dividends, account interest, and corporate-bond coupons.
 */

namespace DichiaroDaMe\Tax\Italy\Y2025;

use DichiaroDaMe\Tax\Italy\Common\RuleSetManifest;

final class Y2025RmRuleSet
{
    public static function manifest(): RuleSetManifest
    {
        return RuleSetManifest::fromArray([
            'schemaVersion' => '1.0.0',
            'taxYear' => RmPolicy::TAX_YEAR,
            'formYear' => RmPolicy::FORM_YEAR,
            'formModel' => 'RedditiPf2026',
            'version' => RmPolicy::RULE_SET_VERSION,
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
            'algorithm' => 'Convert every supported receipt and linked withholding '
                . 'with the immutable snapshot requested for its payment date.',
            'sourceIds' => ['bank-italy-rates-api-v1', 'tuir-art9-comma2'],
            'test' => 'RmCalculationEngineTest::testGoldenIncomeUsesPaymentDateAndGrossBase',
        ], [
            'id' => 'RM-SCOPE-001',
            'algorithm' => 'Support only explicitly classified foreign dividends, '
                . 'foreign account interest and documented corporate-bond coupons; '
                . 'block payment in lieu, return of capital and unclassified income.',
            'sourceIds' => ['tuir-art44', 'redditi-pf-2026-rm'],
            'test' => 'RmCalculationEngineTest::testAmbiguousCategoryBlocksSelectively',
        ], [
            'id' => 'RM-PAYMENT-001',
            'algorithm' => 'Include supported capital income in tax year 2025 only '
                . 'when the canonical payment date falls in 2025.',
            'sourceIds' => ['tuir-art45', 'redditi-pf-2026-rm'],
            'test' => 'RmCalculationEngineTest::testPaymentDateBoundaryIsExplicit',
        ], [
            'id' => 'RM-WITHHOLDING-001',
            'algorithm' => 'Require an evidence record for every income receipt and '
                . 'link same-date, same-instrument foreign withholding separately.',
            'sourceIds' => ['tuir-art18', 'redditi-pf-2026-rm'],
            'test' => 'RmCalculationEngineTest::testGoldenIncomeUsesPaymentDateAndGrossBase',
        ], [
            'id' => 'RM-TAX-001',
            'algorithm' => 'Apply 26 percent to the gross EUR amount for supported '
                . 'categories without netting foreign withholding or granting a credit.',
            'sourceIds' => [
                'tuir-art18',
                'dpr600-art26',
                'dpr600-art27',
                'redditi-pf-2026-rm',
            ],
            'test' => 'RmCalculationEngineTest::testGoldenIncomeUsesPaymentDateAndGrossBase',
        ], [
            'id' => 'RM-CONTROL-001',
            'algorithm' => 'Compare CRS, Dividend Report and 1042-S amounts against '
                . 'analytic event aggregates at declared precision without overwriting them.',
            'sourceIds' => ['redditi-pf-2026-rm'],
            'test' => 'RmCalculationEngineTest::testControlRoundingNeverOverridesAnalyticTotals',
        ], [
            'id' => 'RM-FORM-001',
            'algorithm' => 'Map dividends as RM31 type H, account interest as RM31 '
                . 'type G and supported bond coupons to RM32 using whole-euro rounding.',
            'sourceIds' => ['d239-art4', 'redditi-pf-2026-rm'],
            'test' => 'RmFormMapperTest::testMapsRm31AndAggregatedRm32Rows',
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
            'url' => self::normattiva('presidente.repubblica', 'decreto', '1986-12-22', '917', 'art9'),
        ], [
            'id' => 'tuir-art18',
            'document' => 'DPR 22 dicembre 1986 n. 917 - TUIR',
            'pageOrSection' => 'Article 18, substitute taxation for foreign income',
            'url' => self::normattiva('presidente.repubblica', 'decreto', '1986-12-22', '917', 'art18'),
        ], [
            'id' => 'tuir-art44',
            'document' => 'DPR 22 dicembre 1986 n. 917 - TUIR',
            'pageOrSection' => 'Article 44, capital-income categories',
            'url' => self::normattiva('presidente.repubblica', 'decreto', '1986-12-22', '917', 'art44'),
        ], [
            'id' => 'tuir-art45',
            'document' => 'DPR 22 dicembre 1986 n. 917 - TUIR',
            'pageOrSection' => 'Article 45, capital-income determination',
            'url' => self::normattiva('presidente.repubblica', 'decreto', '1986-12-22', '917', 'art45'),
        ], [
            'id' => 'dpr600-art26',
            'document' => 'DPR 29 settembre 1973 n. 600',
            'pageOrSection' => 'Article 26, interest withholding',
            'url' => self::normattiva('presidente.repubblica', 'decreto', '1973-09-29', '600', 'art26'),
        ], [
            'id' => 'dpr600-art27',
            'document' => 'DPR 29 settembre 1973 n. 600',
            'pageOrSection' => 'Article 27, profit withholding',
            'url' => self::normattiva('presidente.repubblica', 'decreto', '1973-09-29', '600', 'art27'),
        ], [
            'id' => 'd239-art4',
            'document' => 'Decreto legislativo 1 aprile 1996 n. 239',
            'pageOrSection' => 'Article 4, income without substitute tax',
            'url' => self::normattiva('stato', 'decreto.legislativo', '1996-04-01', '239', 'art4'),
        ], [
            'id' => 'redditi-pf-2026-rm',
            'document' => 'Redditi PF 2026 - Istruzioni Fascicolo 2',
            'pageOrSection' => 'Quadro RM, pages 20-22; Appendix page 63',
            'url' => 'https://infoprecompilata.agenziaentrate.gov.it/portale/'
                . 'documents/d/guest/pf2_istruzioni_2026.pdf',
        ]];
    }

    private static function normattiva(
        string $authority,
        string $type,
        string $date,
        string $number,
        string $article
    ): string {
        return 'https://www.normattiva.it/uri-res/N2Ls?urn%3Anir%3A'
            . $authority . '%3A' . $type . '%3A' . $date . '%3B'
            . $number . '~' . $article . '=';
    }

    private function __construct()
    {
    }
}
