/**
 * Purpose: Defines strict browser contracts for the stateless 2025 Quadro RM release.
 * Boundaries:
 * - Financial values remain decimal strings; no identity or persistence handle is present.
 */
import {
  CalculationScenario,
  CanonicalEvent,
  TaxDetermination,
} from '../../domain/canonical-model';
import { ExchangeRateSnapshot } from '../reference-data/reference-data-model';

export const RM_RULE_SET_VERSION = 'it-2025-pf2026.0.3.0';

export type RmSupportedCategory =
  | 'foreign_dividend_non_qualified'
  | 'foreign_account_interest'
  | 'foreign_corporate_bond_coupon';

export type RmClassificationCategory =
  | RmSupportedCategory
  | 'payment_in_lieu'
  | 'return_of_capital'
  | 'unclassified'
  | 'unsupported';

export interface RmIncomeClassification {
  readonly eventFingerprint: string;
  readonly category: RmClassificationCategory;
  readonly stateCode: string;
  readonly rationale: string;
  readonly sourceDocumentHash: string;
  readonly sourceLocator: string;
}

export interface RmWithholdingLink {
  readonly incomeFingerprint: string;
  readonly withholdingFingerprints: readonly string[];
  readonly rationale: string;
  readonly sourceDocumentHash: string;
  readonly sourceLocator: string;
}

export interface RmControlReport {
  readonly controlId: string;
  readonly reportType: 'crs' | 'dividend_report' | '1042_s';
  readonly category: RmSupportedCategory;
  readonly stateCode: string;
  readonly amount: Readonly<{ amount: string; currency: 'EUR' }>;
  readonly precision: 'analytic' | 'whole_euro';
  readonly sourceDocumentHash: string;
  readonly sourceLocator: string;
}

export interface RmCalculationRequest {
  readonly schemaVersion: '1.0.0';
  readonly taxYear: '2025';
  readonly formYear: '2026';
  readonly ruleSetVersion: typeof RM_RULE_SET_VERSION;
  readonly scenario: CalculationScenario;
  readonly events: readonly CanonicalEvent[];
  readonly exchangeRates: readonly ExchangeRateSnapshot[];
  readonly incomeClassifications: readonly RmIncomeClassification[];
  readonly withholdingLinks: readonly RmWithholdingLink[];
  readonly controlReports: readonly RmControlReport[];
}

export interface RmRoundedAmount {
  readonly analytic: string;
  readonly rounded: string;
  readonly scale: string;
  readonly method: 'half_up' | 'truncate';
}

export interface RmOperation {
  readonly status: 'complete' | 'blocked';
  readonly incomeFingerprint: string;
  readonly eventType: 'dividend' | 'interest';
  readonly paymentDate: string;
  readonly originalCurrency: string;
  readonly category: RmClassificationCategory;
  readonly stateCode: string;
  readonly formLine: '' | 'RM31' | 'RM32';
  readonly rmTypeCode: 'G' | 'H' | null;
  readonly taxRate: string;
  readonly analyticAmounts: Readonly<Record<string, string>>;
  readonly roundedAmounts: Readonly<Record<string, RmRoundedAmount>>;
  readonly classification: RmIncomeClassification | null;
  readonly withholdingLink: RmWithholdingLink | null;
  readonly determination: TaxDetermination;
  readonly lineage: Readonly<{
    rateSnapshotIds: readonly string[];
    ruleIds: readonly string[];
    inputFingerprints: readonly string[];
    withholdingFingerprints: readonly string[];
    classificationSourceDocumentHash: string;
    classificationSourceLocator: string;
  }>;
  readonly finding: Readonly<{ code: string; reference: string }> | null;
}

export interface RmGroup {
  readonly groupKey: string;
  readonly category: RmSupportedCategory;
  readonly stateCode: string;
  readonly formLine: 'RM31' | 'RM32';
  readonly rmTypeCode: 'G' | 'H' | null;
  readonly incomeFingerprints: readonly string[];
  readonly amounts: Readonly<Record<string, RmRoundedAmount>>;
}

export interface RmControlComparison {
  readonly controlId: string;
  readonly reportType: RmControlReport['reportType'];
  readonly category: RmSupportedCategory;
  readonly stateCode: string;
  readonly authority: 'control_only';
  readonly precision: RmControlReport['precision'];
  readonly analyticAmount: string;
  readonly comparableAmount: string;
  readonly controlAmount: string;
  readonly difference: string;
  readonly status: 'match' | 'needs_review';
  readonly roundingExplanation: string;
  readonly sourceDocumentHash: string;
  readonly sourceLocator: string;
}

export interface RmFormField {
  readonly path: string;
  readonly analytic: string;
  readonly rounded: string;
  readonly scale: '0';
  readonly method: 'half_up';
  readonly sourceTotal: string;
}

export interface RmFormRow {
  readonly rowId: string;
  readonly formLine: 'RM31' | 'RM32';
  readonly typeCode: 'G' | 'H' | null;
  readonly stateCode: string | null;
  readonly category: RmSupportedCategory;
  readonly ratePercent: '26';
  readonly sourceGroupKeys: readonly string[];
  readonly fields: readonly RmFormField[];
}

export interface RmCalculationResponse {
  readonly schemaVersion: '1.0.0';
  readonly status: 'complete' | 'partial' | 'blocked';
  readonly filingReadiness: 'calculation_complete' | 'not_ready';
  readonly taxYear: '2025';
  readonly formYear: '2026';
  readonly ruleSetVersion: typeof RM_RULE_SET_VERSION;
  readonly ruleSetManifestSha256: string;
  readonly scenario: CalculationScenario;
  readonly operations: readonly RmOperation[];
  readonly totals: Readonly<{
    amounts: Readonly<Record<string, RmRoundedAmount>>;
    groups: readonly RmGroup[];
    controls: readonly RmControlComparison[];
    authority: 'canonical_analytic_events';
  }>;
  readonly blockers: readonly Readonly<{ code: string; reference: string }>[];
  readonly calculationSemanticHash: string;
  readonly formMapping: Readonly<{
    schemaVersion: '1.0.0';
    mappingVersion: 'redditi-pf-2026.rm.1.0.0';
    model: 'RedditiPf2026';
    framework: 'RM';
    section: 'II-A';
    rows: readonly RmFormRow[];
  }>;
  readonly semanticHash: string;
}

export interface RmRunInput {
  readonly classifications: readonly RmIncomeClassification[];
  readonly withholdingLinks: readonly RmWithholdingLink[];
  readonly controlReports?: readonly RmControlReport[];
}
