<?php

declare(strict_types=1);

/**
 * Purpose: Supplies the validated 2025/PF-2026 release with bounded RW support.
 * Boundaries:
 * - Supports selected financial assets and evidenced relationships, excluding real estate/crypto.
 */

namespace DichiaroDaMe\Tax\Italy\Y2025;

use DichiaroDaMe\Tax\Italy\Common\RuleSetManifest;

final class Y2025RwRuleSet
{
    public static function manifest(): RuleSetManifest
    {
        return RuleSetManifest::fromArray([
            'schemaVersion' => '1.0.0',
            'taxYear' => RwPolicy::TAX_YEAR,
            'formYear' => RwPolicy::FORM_YEAR,
            'formModel' => 'RedditiPf2026',
            'version' => RwPolicy::RULE_SET_VERSION,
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
            'id' => 'RW-SCOPE-001',
            'algorithm' => 'Accept only documentary EUR values for supported foreign '
                . 'accounts, listed equity, bonds and funds, including assets disposed '
                . 'before year end; never infer unsupported real-estate or crypto treatment.',
            'sourceIds' => ['dl167-art4', 'redditi-pf-2026-rw'],
            'test' => 'RwCalculationEngineTest::testMidYearDisposalRemainsReportable',
        ], [
            'id' => 'RW-DAYS-001',
            'algorithm' => 'Count first and last holding dates inclusively inside the '
                . 'tax year and use the actual 365 or 366 calendar-day denominator.',
            'sourceIds' => ['redditi-pf-2026-rw'],
            'test' => 'RwDayCountConventionTest::testLeapAndBoundaryDates',
        ], [
            'id' => 'RW-IVAFE-001',
            'algorithm' => 'Apply proportional IVAFE at 0.20 percent or 0.40 percent '
                . 'for explicitly flagged preferential jurisdictions, prorated by '
                . 'ownership and inclusive holding days.',
            'sourceIds' => ['dl201-art19', 'redditi-pf-2026-rw'],
            'test' => 'RwCalculationEngineTest::testGoldenScenariosRemainSeparate',
        ], [
            'id' => 'RW-ACCOUNT-001',
            'algorithm' => 'Apply fixed EUR 34.20 current-account IVAFE only when the '
                . 'combined average at the same intermediary exceeds EUR 5,000, '
                . 'prorated by ownership and holding days.',
            'sourceIds' => ['dl201-art19', 'redditi-pf-2026-rw'],
            'test' => 'RwCalculationEngineTest::testCurrentAccountThresholdIsCombined',
        ], [
            'id' => 'RW-AGGREGATE-001',
            'algorithm' => 'Aggregate only rows sharing activity code, foreign state, '
                . 'valuation criterion and IVAFE rate; expose value-weighted days '
                . 'without changing the sum of analytical IVAFE.',
            'sourceIds' => ['redditi-pf-2026-rw'],
            'test' => 'RwCalculationEngineTest::testGoldenScenariosRemainSeparate',
        ], [
            'id' => 'RW-UNITARY-001',
            'algorithm' => 'Expose activity code 20 only for an explicitly evidenced '
                . 'relationship valuation and retain underlying holding tax lineage.',
            'sourceIds' => ['redditi-pf-2026-rw'],
            'test' => 'RwCalculationEngineTest::testUnitaryRequiresRelationshipEvidence',
        ], [
            'id' => 'RW-SELECTION-001',
            'algorithm' => 'Calculate scenarios independently and produce form rows only '
                . 'after an available scenario is explicitly confirmed with evidence.',
            'sourceIds' => ['redditi-pf-2026-rw'],
            'test' => 'RwCalculationEngineTest::testSelectionConfirmationControlsMapping',
        ], [
            'id' => 'RW-FORM-001',
            'algorithm' => 'Map confirmed scenario values to PF-2026 RW columns 3, 4, '
                . '5, 6, 7, 8, 10, 16, 21, 29 and 30 and total IVAFE to RW6.1.',
            'sourceIds' => ['redditi-pf-2026-rw'],
            'test' => 'RwFormMapperTest::testMapsConfirmedScenarioOnly',
        ]];
    }

    /** @return list<array<string,string>> */
    private static function sources(): array
    {
        return [[
            'id' => 'dl167-art4',
            'document' => 'Decreto legge 28 giugno 1990 n. 167',
            'pageOrSection' => 'Article 4, tax monitoring declaration',
            'url' => self::normattiva('decreto.legge', '1990-06-28', '167', 'art4'),
        ], [
            'id' => 'dl201-art19',
            'document' => 'Decreto legge 6 dicembre 2011 n. 201',
            'pageOrSection' => 'Article 19, IVAFE',
            'url' => self::normattiva('decreto.legge', '2011-12-06', '201', 'art19'),
        ], [
            'id' => 'redditi-pf-2026-rw',
            'document' => 'Redditi PF 2026 - Istruzioni Fascicolo 2',
            'pageOrSection' => 'Quadro RW, pages 48-52; Appendix page 66',
            'url' => 'https://infoprecompilata.agenziaentrate.gov.it/portale/'
                . 'documents/d/guest/pf2_istruzioni_2026.pdf',
        ]];
    }

    private static function normattiva(
        string $type,
        string $date,
        string $number,
        string $article
    ): string {
        return 'https://www.normattiva.it/uri-res/N2Ls?urn%3Anir%3Astato%3A'
            . $type . '%3A' . $date . '%3B' . $number . '~' . $article . '=';
    }

    private function __construct()
    {
    }
}
