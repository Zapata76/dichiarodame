<?php

declare(strict_types=1);

/**
 * Purpose: Supplies the validated 2025/PF-2026 framework manifest without RT/RM/RW rules.
 * Boundaries:
 * - Defines shared exchange-rate governance; RT/RM/RW determinations use dedicated rule sets.
 */

namespace DichiaroDaMe\Tax\Italy\Y2025;

use DichiaroDaMe\Tax\Italy\Common\RuleSetManifest;

final class Y2025RuleSet
{
    public static function manifest(): RuleSetManifest
    {
        return RuleSetManifest::fromArray([
            'schemaVersion' => '1.0.0',
            'taxYear' => '2025',
            'formYear' => '2026',
            'formModel' => 'RedditiPf2026',
            'version' => 'it-2025-pf2026.0.1.0',
            'status' => 'validated',
            'releasedAt' => null,
            'fallbackPolicy' => [
                'name' => 'previous_official_rate',
                'maximumPreviousDays' => '7',
            ],
            'rules' => [[
                'id' => 'FX-OFFICIAL-001',
                'algorithm' => 'Use the exact official day or the nearest previous '
                    . 'official observation under TUIR article 9(2). Search is '
                    . 'bounded at seven days; block instead of applying the '
                    . 'not-yet-implemented monthly fallback.',
                'sourceIds' => [
                    'bank-italy-rates-api-v1',
                    'tuir-art9-comma2',
                ],
                'test' => 'RuleGovernanceTest::'
                    . 'testY2025ManifestHasExplicitYearsSourcesAndPolicy',
            ]],
            'sourceCatalog' => [[
                'id' => 'bank-italy-rates-api-v1',
                'document' => 'Tassi di Cambio REST API versione 1.0',
                'pageOrSection' => 'Pages 1, 3 and 9: base URL, daily rates and daily time series',
                'url' => 'https://www.bancaditalia.it/compiti/operazioni-cambi/Nuove_Istruzioni_tecnico-operative.pdf',
            ], [
                'id' => 'tuir-art9-comma2',
                'document' => 'DPR 22 dicembre 1986 n. 917 - TUIR',
                'pageOrSection' => 'Article 9, paragraph 2',
                'url' => 'https://www.normattiva.it/uri-res/N2Ls?urn%3Anir%3A'
                    . 'presidente.repubblica%3Adecreto%3A1986-12-22%3B917~art9=',
            ], [
                'id' => 'redditi-pf-2026-fascicolo-2',
                'document' => 'Redditi PF 2026 - Istruzioni Fascicolo 2',
                'pageOrSection' => 'Official model source catalog; form calculations use dedicated RT/RM/RW rule sets',
                'url' => 'https://infoprecompilata.agenziaentrate.gov.it/portale/quadro-rl',
            ]],
        ]);
    }

    private function __construct()
    {
    }
}
