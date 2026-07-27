/**
 * Purpose: Bundles the immutable governed releases and official source links used by exports.
 * Boundaries:
 * - Contains no tax algorithm, mutable state, network call, or user data.
 */
import { GovernedRuleRelease } from './export-model';

export const DOSSIER_APP_VERSION = '0.1.0-alpha.0';
export const DOSSIER_BUILD_REVISION = 'release:0.1.0-alpha.0';

export const GOVERNED_RULE_RELEASES: readonly GovernedRuleRelease[] = [
  {
    framework: 'RT',
    version: 'it-2025-pf2026.0.2.0',
    manifestSha256:
      'dc68c97eda5fe4de91d1bccc5a2161b43b2c1e85d20336d1f7ee097553862203',
    sources: [
      {
        id: 'tuir-art67',
        url: 'https://www.normattiva.it/uri-res/N2Ls?urn%3Anir%3Apresidente.repubblica%3Adecreto%3A1986-12-22%3B917~art67=',
      },
      {
        id: 'tuir-art68',
        url: 'https://www.normattiva.it/uri-res/N2Ls?urn%3Anir%3Apresidente.repubblica%3Adecreto%3A1986-12-22%3B917~art68=',
      },
      {
        id: 'redditi-pf-2026-rt',
        url: 'https://infoprecompilata.agenziaentrate.gov.it/portale/quadro-rt',
      },
    ],
  },
  {
    framework: 'RM',
    version: 'it-2025-pf2026.0.3.0',
    manifestSha256:
      '80e08f63d945dfaedc13dbcb2721e69a315ac7d134cdff325741a6326482c0b3',
    sources: [
      {
        id: 'tuir-art18',
        url: 'https://www.normattiva.it/uri-res/N2Ls?urn%3Anir%3Apresidente.repubblica%3Adecreto%3A1986-12-22%3B917~art18=',
      },
      {
        id: 'tuir-art44',
        url: 'https://www.normattiva.it/uri-res/N2Ls?urn%3Anir%3Apresidente.repubblica%3Adecreto%3A1986-12-22%3B917~art44=',
      },
      {
        id: 'redditi-pf-2026-rm',
        url: 'https://infoprecompilata.agenziaentrate.gov.it/portale/documents/d/guest/pf2_istruzioni_2026.pdf',
      },
    ],
  },
  {
    framework: 'RW',
    version: 'it-2025-pf2026.0.4.0',
    manifestSha256:
      '236c760c1ba85d638cdc499720236033fb2455190964938c9310269f8666a1ee',
    sources: [
      {
        id: 'dl167-art4',
        url: 'https://www.normattiva.it/uri-res/N2Ls?urn%3Anir%3Astato%3Adecreto.legge%3A1990-06-28%3B167~art4=',
      },
      {
        id: 'dl201-art19',
        url: 'https://www.normattiva.it/uri-res/N2Ls?urn%3Anir%3Astato%3Adecreto.legge%3A2011-12-06%3B201~art19=',
      },
      {
        id: 'redditi-pf-2026-rw',
        url: 'https://infoprecompilata.agenziaentrate.gov.it/portale/documents/d/guest/pf2_istruzioni_2026.pdf',
      },
    ],
  },
];
