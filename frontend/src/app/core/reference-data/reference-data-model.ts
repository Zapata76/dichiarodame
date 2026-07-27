/**
 * Purpose: Defines strict browser contracts for governed rule sets and rate snapshots.
 * Boundaries:
 * - Financial rates are decimal strings; models contain no identity or persistence handle.
 */

export type RuleReleaseStatus =
  | 'draft'
  | 'validated'
  | 'released'
  | 'deprecated';

export interface RuleSource {
  readonly id: string;
  readonly document: string;
  readonly pageOrSection: string;
  readonly url: string;
}

export interface RuleManifest {
  readonly schemaVersion: '1.0.0';
  readonly taxYear: string;
  readonly formYear: string;
  readonly formModel: string;
  readonly version: string;
  readonly status: RuleReleaseStatus;
  readonly releasedAt: string | null;
  readonly fallbackPolicy: Readonly<{
    name: string;
    maximumPreviousDays: string;
  }>;
  readonly rules: readonly Readonly<{
    id: string;
    algorithm: string;
    sourceIds: readonly string[];
    test: string;
  }>[];
  readonly sourceCatalog: readonly RuleSource[];
  readonly manifestSha256: string;
}

export interface FormCatalog {
  readonly schemaVersion: '1.0.0';
  readonly model: string;
  readonly formYear: string;
  readonly taxYear: string;
  readonly mappings: readonly Readonly<{
    framework: string;
    status: 'validated' | 'unavailable';
    mappingVersion: string | null;
    scope: string | null;
  }>[];
}

export interface RuleSetCatalogResponse {
  readonly schemaVersion: '1.0.0';
  readonly ruleSets: readonly RuleManifest[];
  readonly formCatalogs: readonly FormCatalog[];
  readonly futureRuleSets: 'unavailable_until_official_sources';
}

export interface ManualRateAdjustment {
  readonly rate: string;
  readonly reason: string;
}

export interface ReferenceRateItem {
  readonly requestId: string;
  readonly date: string;
  readonly baseCurrency: string;
  readonly quoteCurrency: string;
  readonly manualAdjustment: ManualRateAdjustment | null;
}

export interface ReferenceRateRequest {
  readonly schemaVersion: '1.0.0';
  readonly taxYear: string;
  readonly formYear: string;
  readonly ruleSetVersion: string;
  readonly requests: readonly ReferenceRateItem[];
}

export interface ExchangeRateSnapshot {
  readonly schemaVersion: '1.0.0';
  readonly snapshotId: string;
  readonly baseCurrency: string;
  readonly quoteCurrency: string;
  readonly requestedDate: string;
  readonly effectiveDate: string;
  readonly rate: string;
  readonly sourceId: string;
  readonly datasetSha256: string | null;
  readonly fallbackApplied: boolean;
  readonly fallbackPolicy: string;
  readonly manualReason: string | null;
  readonly ruleSetVersion: string;
}

export interface ReferenceRateResult {
  readonly requestId: string;
  readonly status: 'resolved' | 'blocked';
  readonly snapshot: ExchangeRateSnapshot | null;
  readonly finding: Readonly<{
    code: string;
    message: string;
  }> | null;
}

export interface ReferenceRateResponse {
  readonly schemaVersion: '1.0.0';
  readonly status: 'complete' | 'blocked';
  readonly taxYear: string;
  readonly formYear: string;
  readonly ruleSetVersion: string;
  readonly ruleSetManifestSha256: string;
  readonly results: readonly ReferenceRateResult[];
}

export interface StoredExchangeRateSnapshot extends ExchangeRateSnapshot {
  readonly requestId: string;
}
