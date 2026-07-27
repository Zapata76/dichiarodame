/**
 * Purpose: Defines memory-only dossier artifacts, readiness, and manifest contracts.
 * Boundaries:
 * - Contains no DOM, HTTP, filesystem path, original file bytes, or passphrase.
 */
export type DossierStatus = 'DRAFT' | 'REVIEW' | 'BLOCKED' | 'FINALIZED';
export type WorkflowStepStatus =
  | 'complete'
  | 'current'
  | 'blocked'
  | 'pending';

export interface WorkflowIssue {
  readonly code: string;
  readonly reference: string;
}

export interface WorkflowStep {
  readonly stepId: string;
  readonly route: string;
  readonly status: WorkflowStepStatus;
}

export interface DossierReadiness {
  readonly status: DossierStatus;
  readonly eligibleForFinalization: boolean;
  readonly blockers: readonly WorkflowIssue[];
  readonly reviews: readonly WorkflowIssue[];
  readonly warnings: readonly WorkflowIssue[];
  readonly steps: readonly WorkflowStep[];
}

export interface MemoryArtifact {
  readonly filename: string;
  readonly mediaType: string;
  readonly bytes: Uint8Array;
  readonly contentSha256: string;
  readonly role:
    | 'case'
    | 'state'
    | 'rt'
    | 'rm'
    | 'rw'
    | 'summary'
    | 'manifest'
    | 'dossier';
}

export interface DossierBundle {
  readonly status: DossierStatus;
  readonly exportedAtLocal: string;
  readonly artifacts: readonly MemoryArtifact[];
}

export interface DossierExportOptions {
  readonly passphrase: string;
  readonly finalizationConfirmed: boolean;
  readonly includeZip: boolean;
}

export interface ManifestOutput {
  readonly filename: string;
  readonly mediaType: string;
  readonly role: MemoryArtifact['role'];
  readonly sha256: string;
  readonly byteLength: string;
}

export interface DossierManifest {
  readonly schemaVersion: '1.0.0';
  readonly status: DossierStatus;
  readonly app: Readonly<{
    version: string;
    buildRevision: string;
    edition: 'community-local';
  }>;
  readonly caseSchemaVersion: '1.0.0';
  readonly taxYear: string;
  readonly formYear: string;
  readonly exportedAtLocal: string;
  readonly adapters: readonly Readonly<{
    id: string;
    version: string;
  }>[];
  readonly documents: readonly Readonly<{
    documentId: string;
    role: string;
    sha256: string;
  }>[];
  readonly documentChecklist: readonly Readonly<{
    checklistId: string;
    required: boolean;
    present: boolean;
  }>[];
  readonly ruleReleases: readonly GovernedRuleRelease[];
  readonly exchangeRateSources: readonly Readonly<{
    sourceId: string;
    datasetSha256: string;
    ruleSetVersion: string;
  }>[];
  readonly adjustments: readonly Readonly<{
    adjustmentId: string;
    reason: string;
    createdAtLocal: string;
  }>[];
  readonly scenarios: readonly Readonly<{
    scenarioId: string;
    kind: string;
    selected: boolean;
  }>[];
  readonly reconciliationState: string;
  readonly blockers: readonly WorkflowIssue[];
  readonly reviews: readonly WorkflowIssue[];
  readonly warnings: readonly WorkflowIssue[];
  readonly outputs: readonly ManifestOutput[];
  readonly disclaimer: string;
}

export interface GovernedRuleRelease {
  readonly framework: 'RT' | 'RM' | 'RW';
  readonly version: string;
  readonly manifestSha256: string;
  readonly sources: readonly Readonly<{
    id: string;
    url: string;
  }>[];
}
