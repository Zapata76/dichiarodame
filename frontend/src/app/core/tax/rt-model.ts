/**
 * Purpose: Defines strict browser contracts for the stateless 2025 Quadro RT release.
 * Boundaries:
 * - Financial values remain decimal strings; no identity or persistence handle is present.
 */
import {
  Adjustment,
  CalculationScenario,
  CanonicalEvent,
  Instrument,
  LotAllocation,
  TaxDetermination,
  TaxLot,
} from '../../domain/canonical-model';
import { ExchangeRateSnapshot } from '../reference-data/reference-data-model';

export const RT_RULE_SET_VERSION = 'it-2025-pf2026.0.2.0';

export type RtClassificationCategory =
  | 'ordinary_equity_non_qualified'
  | 'unreviewed'
  | 'unsupported';

export interface RtInstrumentClassification {
  readonly instrumentId: string;
  readonly category: RtClassificationCategory;
  readonly rationale: string;
  readonly sourceDocumentHash: string;
  readonly sourceLocator: string;
}

export interface RtPriorLoss {
  readonly lossId: string;
  readonly taxYear: string;
  readonly sourceType: 'prior_return' | 'intermediary_certificate';
  readonly amount: Readonly<{ amount: string; currency: 'EUR' }>;
  readonly sourceDocumentHash: string;
  readonly sourceLocator: string;
}

export interface RtRealizedComparison {
  readonly disposalFingerprint: string;
  readonly realizedResult: Readonly<{ amount: string; currency: 'EUR' }>;
  readonly sourceDocumentHash: string;
  readonly sourceLocator: string;
}

export interface RtCalculationRequest {
  readonly schemaVersion: '1.0.0';
  readonly taxYear: '2025';
  readonly formYear: '2026';
  readonly ruleSetVersion: typeof RT_RULE_SET_VERSION;
  readonly scenario: CalculationScenario;
  readonly events: readonly CanonicalEvent[];
  readonly openingLots: readonly TaxLot[];
  readonly adjustments: readonly Adjustment[];
  readonly instruments: readonly Instrument[];
  readonly exchangeRates: readonly ExchangeRateSnapshot[];
  readonly instrumentClassifications: readonly RtInstrumentClassification[];
  readonly priorLosses: readonly RtPriorLoss[];
  readonly realizedComparisons: readonly RtRealizedComparison[];
}

export interface RtRoundedAmount {
  readonly analytic: string;
  readonly rounded: string;
  readonly scale: string;
  readonly method: 'half_up' | 'truncate';
}

export interface RtOperation {
  readonly status: 'complete' | 'blocked';
  readonly instrumentId: string;
  readonly disposalFingerprint: string;
  readonly tradeDate: string;
  readonly quantity: string;
  readonly originalCurrency: string;
  readonly analyticAmounts: Readonly<Record<string, string>>;
  readonly roundedAmounts: Readonly<Record<string, RtRoundedAmount>>;
  readonly allocations: readonly LotAllocation[];
  readonly determination: TaxDetermination;
  readonly lineage: Readonly<{
    rateSnapshotIds: readonly string[];
    lotIds: readonly string[];
    ruleIds: readonly string[];
    inputFingerprints: readonly string[];
  }>;
  readonly realizedComparison: Readonly<{
    authority: 'control_only';
    analyticResult: string;
    brokerResult: string;
    difference: string;
    sourceDocumentHash: string;
    sourceLocator: string;
  }> | null;
  readonly finding: Readonly<{ code: string; reference: string }> | null;
  readonly classification: RtInstrumentClassification | null;
}

export interface RtFormMapping {
  readonly schemaVersion: '1.0.0';
  readonly mappingVersion: 'redditi-pf-2026.rt.1.0.0';
  readonly model: 'RedditiPf2026';
  readonly framework: 'RT';
  readonly section: 'II-A/II-B';
  readonly fields: readonly Readonly<{
    path: string;
    analytic: string;
    rounded: string;
    scale: '0';
    method: 'half_up';
    sourceTotal: string;
  }>[];
}

export interface RtCalculationResponse {
  readonly schemaVersion: '1.0.0';
  readonly status: 'complete' | 'partial' | 'blocked';
  readonly filingReadiness: 'calculation_complete' | 'not_ready';
  readonly taxYear: '2025';
  readonly formYear: '2026';
  readonly ruleSetVersion: typeof RT_RULE_SET_VERSION;
  readonly ruleSetManifestSha256: string;
  readonly scenario: CalculationScenario;
  readonly operations: readonly RtOperation[];
  readonly totals: Readonly<{
    amounts: Readonly<Record<string, RtRoundedAmount>>;
    lossApplications: readonly Readonly<Record<string, unknown>>[];
  }>;
  readonly residualLots: readonly TaxLot[];
  readonly blockers: readonly Readonly<{ code: string; reference: string }>[];
  readonly calculationSemanticHash: string;
  readonly formMapping: RtFormMapping;
  readonly semanticHash: string;
}

export interface RtRunInput {
  readonly classifications: readonly RtInstrumentClassification[];
  readonly priorLosses: readonly RtPriorLoss[];
  readonly realizedComparisons?: readonly RtRealizedComparison[];
}
