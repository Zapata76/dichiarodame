/**
 * Purpose: Defines strict browser contracts for the stateless 2025 Quadro RW release.
 * Boundaries:
 * - All financial values are decimal strings and no identity/persistence handle is present.
 */

export const RW_RULE_SET_VERSION = 'it-2025-pf2026.0.4.0';

export type RwScenarioId =
  | 'scenario.rw.analytical'
  | 'scenario.rw.homogeneous'
  | 'scenario.rw.unitary';

export type RwCategory =
  | 'current_account'
  | 'listed_equity'
  | 'foreign_bond'
  | 'foreign_fund';

export type RwValueCriterion =
  | 'market_value'
  | 'nominal_value'
  | 'redemption_value'
  | 'acquisition_cost';

export interface RwHoldingPeriod {
  readonly holdingId: string;
  readonly relationshipId: string;
  readonly intermediaryGroupId: string;
  readonly assetId: string;
  readonly category: RwCategory;
  readonly stateCode: string;
  readonly ownershipPercent: string;
  readonly valueCriterion: RwValueCriterion;
  readonly periodStart: string;
  readonly periodEnd: string;
  readonly initialValue: RwMoney;
  readonly finalValue: RwMoney;
  readonly averageValue: RwMoney | null;
  readonly maximumValue: RwMoney | null;
  readonly preferentialJurisdiction: boolean;
  readonly sourceDocumentHash: string;
  readonly sourceLocator: string;
}

export interface RwRelationshipValuation {
  readonly relationshipId: string;
  readonly stateCode: string;
  readonly ownershipPercent: string;
  readonly valueCriterion: RwValueCriterion;
  readonly periodStart: string;
  readonly periodEnd: string;
  readonly initialValue: RwMoney;
  readonly finalValue: RwMoney;
  readonly preferentialJurisdiction: boolean;
  readonly sourceDocumentHash: string;
  readonly sourceLocator: string;
}

export interface RwScenarioSelection {
  readonly scenarioId: RwScenarioId;
  readonly confirmed: boolean;
  readonly rationale: string;
  readonly sourceDocumentHash: string;
  readonly sourceLocator: string;
}

export interface RwCalculationRequest {
  readonly schemaVersion: '1.0.0';
  readonly taxYear: '2025';
  readonly formYear: '2026';
  readonly ruleSetVersion: typeof RW_RULE_SET_VERSION;
  readonly holdingPeriods: readonly RwHoldingPeriod[];
  readonly relationshipValuations: readonly RwRelationshipValuation[];
  readonly scenarioSelection: RwScenarioSelection | null;
}

export interface RwRounded {
  readonly analytic: string;
  readonly rounded: string;
  readonly scale: string;
  readonly method: 'half_up' | 'truncate';
}

export interface RwScenarioRow {
  readonly rowId: string;
  readonly relationshipId: string;
  readonly intermediaryGroupId: string;
  readonly sourceHoldingIds: readonly string[];
  readonly activityCode: string;
  readonly category: string;
  readonly stateCode: string;
  readonly ownershipPercent: string;
  readonly valueCriterion: RwValueCriterion;
  readonly valueCriterionCode: string;
  readonly periodStart: string;
  readonly periodEnd: string;
  readonly days: string;
  readonly weightedAverageDays: string;
  readonly initialValue: string;
  readonly finalValue: string;
  readonly taxBase: string;
  readonly ivafe: RwRounded;
  readonly monitoringOnly: boolean;
  readonly preferentialJurisdiction: boolean;
  readonly lineage: Readonly<{
    ruleIds: readonly string[];
    sourceDocumentHash?: string;
    sourceLocator?: string;
  }>;
}

export interface RwScenario {
  readonly scenarioId: RwScenarioId;
  readonly label: string;
  readonly available: boolean;
  readonly rows: readonly RwScenarioRow[];
  readonly summary: Readonly<{
    rowCount: string;
    initialValue: string;
    finalValue: string;
    ivafe: RwRounded;
  }>;
  readonly blockers: readonly RwFinding[];
}

export interface RwFinding {
  readonly code: string;
  readonly reference: string;
}

export interface RwComparison {
  readonly scenarioId: RwScenarioId;
  readonly available: boolean;
  readonly rowCount: string;
  readonly rowCountDifference: string;
  readonly initialValueDifference: string;
  readonly finalValueDifference: string;
  readonly ivafeDifference: string;
  readonly explanation: string;
}

export interface RwFormField {
  readonly path: string;
  readonly analytic: string;
  readonly rounded: string;
  readonly scale: string;
  readonly method: string;
  readonly source: string;
}

export interface RwCalculationResponse {
  readonly schemaVersion: '1.0.0';
  readonly status: 'complete' | 'blocked';
  readonly filingReadiness: 'calculation_complete' | 'not_ready';
  readonly taxYear: '2025';
  readonly formYear: '2026';
  readonly ruleSetVersion: typeof RW_RULE_SET_VERSION;
  readonly ruleSetManifestSha256: string;
  readonly scenarioSelection: RwScenarioSelection | null;
  readonly selectedScenarioId: RwScenarioId | null;
  readonly scenarios: readonly RwScenario[];
  readonly comparisons: readonly RwComparison[];
  readonly blockers: readonly RwFinding[];
  readonly calculationSemanticHash: string;
  readonly formMapping: Readonly<{
    mappingVersion: 'redditi-pf-2026.rw.1.0.0';
    model: 'RedditiPf2026';
    framework: 'RW';
    section: 'RW';
    scenarioId: RwScenarioId | null;
    rows: readonly Readonly<{
      rowId: string;
      sourceRowId: string;
      sourceHoldingIds: readonly string[];
      fields: readonly RwFormField[];
    }>[];
    totals: readonly RwFormField[];
  }>;
  readonly semanticHash: string;
}

export interface RwMoney {
  readonly amount: string;
  readonly currency: 'EUR';
}
