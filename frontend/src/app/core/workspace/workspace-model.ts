/**
 * Purpose: Defines the volatile application workspace and its explicit lifecycle states.
 * Boundaries:
 * - Contains no browser persistence, file bytes, network handles, or tax-rule logic.
 */
import {
  Adjustment,
  CalculationScenario,
  CanonicalEvent,
  Instrument,
  LotAllocation,
  RawRecord,
  SourceDocumentRef,
  TaxDetermination,
  TaxLot,
  TransferLink,
} from '../../domain/canonical-model';

export const WORKSPACE_SCHEMA_VERSION = '1.0.0' as const;

export const WORKSPACE_STATES = [
  'empty',
  'selecting_files',
  'parsing',
  'normalizing',
  'needs_documents',
  'needs_review',
  'blocked',
  'reconciled',
  'calculating',
  'calculated',
  'export_required',
  'exported',
  'import_failed',
  'runtime_not_local',
  'unsupported_rule_set',
] as const;

export type WorkspaceState = (typeof WORKSPACE_STATES)[number];

export type WorkspaceScalar = string | boolean | null;
export type WorkspaceRecord = Readonly<Record<string, WorkspaceScalar>>;

export interface WorkspaceAuditEntry {
  readonly auditId: string;
  readonly actor: 'local-session';
  readonly action: string;
  readonly occurredAtLocal: string;
  readonly reason: string | null;
}

export interface SessionWorkspace {
  readonly schemaVersion: typeof WORKSPACE_SCHEMA_VERSION;
  readonly caseId: string;
  readonly taxYear: string;
  readonly formYear: string;
  readonly ruleSetVersion: string;
  readonly state: WorkspaceState;
  readonly createdAtLocal: string;
  readonly updatedAtLocal: string;
  readonly sourceDocumentRefs: readonly SourceDocumentRef[];
  readonly rawRecords: readonly RawRecord[];
  readonly canonicalEvents: readonly CanonicalEvent[];
  readonly instruments: readonly Instrument[];
  readonly taxLots: readonly TaxLot[];
  readonly lotAllocations: readonly LotAllocation[];
  readonly transferLinks: readonly TransferLink[];
  readonly reconciliation: readonly WorkspaceRecord[];
  readonly exchangeRates: readonly WorkspaceRecord[];
  readonly adjustments: readonly Adjustment[];
  readonly calculationScenarios: readonly CalculationScenario[];
  readonly taxDeterminations: readonly TaxDetermination[];
  readonly formMappings: readonly WorkspaceRecord[];
  readonly brokerComparisons: readonly WorkspaceRecord[];
  readonly workspaceAudit: readonly WorkspaceAuditEntry[];
}

export interface CreateWorkspaceInput {
  readonly taxYear: string;
  readonly formYear: string;
  readonly ruleSetVersion: string;
}

export function createEmptyWorkspace(
  input: CreateWorkspaceInput,
  caseId: string,
  timestamp: string,
): SessionWorkspace {
  return {
    schemaVersion: WORKSPACE_SCHEMA_VERSION,
    caseId,
    taxYear: input.taxYear,
    formYear: input.formYear,
    ruleSetVersion: input.ruleSetVersion,
    state: 'empty',
    createdAtLocal: timestamp,
    updatedAtLocal: timestamp,
    sourceDocumentRefs: [],
    rawRecords: [],
    canonicalEvents: [],
    instruments: [],
    taxLots: [],
    lotAllocations: [],
    transferLinks: [],
    reconciliation: [],
    exchangeRates: [],
    adjustments: [],
    calculationScenarios: [],
    taxDeterminations: [],
    formMappings: [],
    brokerComparisons: [],
    workspaceAudit: [],
  };
}
