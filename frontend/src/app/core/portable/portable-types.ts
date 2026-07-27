/**
 * Purpose: Defines versioned encrypted envelopes and logical case/state payloads.
 * Boundaries:
 * - Original document bytes, filesystem paths, passphrases, and server locations are forbidden.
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
import {
  WorkspaceAuditEntry,
  WorkspaceRecord,
  WorkspaceState,
} from '../workspace/workspace-model';

export const PORTABLE_FORMAT_VERSION = '1.0.0' as const;
export const CASE_MAGIC = 'DICHIARO_DA_ME_CASE' as const;
export const STATE_MAGIC = 'DICHIARO_DA_ME_STATE' as const;

export type PortableKind = 'case' | 'state';

export interface PortableIntegrity {
  readonly algorithm: 'SHA-256';
  readonly contentSha256: string;
}

export interface PortableHeader {
  readonly magic: typeof CASE_MAGIC | typeof STATE_MAGIC;
  readonly formatVersion: typeof PORTABLE_FORMAT_VERSION;
  readonly schemaVersion: '1.0.0';
  readonly payloadKind: PortableKind;
}

export interface PortableManifest {
  readonly appVersion: string;
  readonly buildRevision: string;
  readonly caseSchemaVersion: '1.0.0';
  readonly taxYear: string;
  readonly adapterVersions: readonly string[];
  readonly ruleSetVersion: string;
  readonly exportedAtLocal: string;
  readonly sourceManifestSha256: string;
}

export interface PortableCasePayload {
  readonly header: PortableHeader & { readonly payloadKind: 'case' };
  readonly manifest: PortableManifest;
  readonly workspaceMetadata: {
    readonly caseId: string;
    readonly formYear: string;
    readonly state: WorkspaceState;
    readonly createdAtLocal: string;
    readonly updatedAtLocal: string;
  };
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
  readonly scenarios: readonly CalculationScenario[];
  readonly taxDeterminations: readonly TaxDetermination[];
  readonly formMappings: readonly WorkspaceRecord[];
  readonly brokerComparisons: readonly WorkspaceRecord[];
  readonly workspaceAudit: readonly WorkspaceAuditEntry[];
  readonly integrity: PortableIntegrity;
}

export interface PortableStatePayload {
  readonly header: PortableHeader & { readonly payloadKind: 'state' };
  readonly sourceCaseManifestHash: string;
  readonly taxYear: string;
  readonly openTaxLots: readonly TaxLot[];
  readonly openPositions: readonly WorkspaceRecord[];
  readonly cashCarryForward: readonly WorkspaceRecord[];
  readonly unusedCapitalLosses: readonly WorkspaceRecord[];
  readonly rwOpeningValues: readonly WorkspaceRecord[];
  readonly pendingTransfers: readonly TransferLink[];
  readonly unsupportedItemsToCarry: readonly WorkspaceRecord[];
  readonly ruleSetReference: string;
  readonly integrity: PortableIntegrity;
}

export interface PortableKdf {
  readonly name: 'PBKDF2-HMAC-SHA-256';
  readonly iterations: number;
  readonly saltBase64: string;
}

export interface PortableEncryption {
  readonly algorithm: 'AES-256-GCM';
  readonly nonceBase64: string;
  readonly tagLengthBits: 128;
  readonly kdf: PortableKdf;
  readonly ciphertextBase64: string;
  readonly authenticationTagBase64: string;
}

export interface EncryptedPortableEnvelope {
  readonly magic: typeof CASE_MAGIC | typeof STATE_MAGIC;
  readonly formatVersion: typeof PORTABLE_FORMAT_VERSION;
  readonly payloadKind: PortableKind;
  readonly encryption: PortableEncryption;
}

export interface ClearPortableCase {
  readonly magic: 'DICHIARO_DA_ME_CASE_CLEAR';
  readonly formatVersion: typeof PORTABLE_FORMAT_VERSION;
  readonly warning: 'UNENCRYPTED_LOCAL_EXPORT';
  readonly payload: PortableCasePayload;
}

export interface PortableArtifact {
  readonly filename: string;
  readonly bytes: Uint8Array;
  readonly contentSha256: string;
  readonly encrypted: boolean;
  readonly kind: PortableKind;
}
