/**
 * Purpose: Serializes, migrates, and integrity-checks logical case/state payloads.
 * Responsibilities:
 * - Produce deterministic manifests and verify integrity before accepting migrations.
 * Boundaries:
 * - Performs no encryption, download, network access, or workspace mutation.
 */
import { Injectable } from '@angular/core';
import { canonicalStringify } from '../../domain/serialization/canonical-serialization';
import {
  SessionWorkspace,
  WORKSPACE_SCHEMA_VERSION,
} from '../workspace/workspace-model';
import { sha256Hex, utf8 } from './portable-bytes';
import { PortableFileError } from './portable-file-error';
import {
  CASE_MAGIC,
  PORTABLE_FORMAT_VERSION,
  PortableCasePayload,
  PortableStatePayload,
  STATE_MAGIC,
} from './portable-types';
import {
  assertCasePayload,
  assertStateContent,
  assertStatePayload,
  validateWorkspace,
} from './portable-validation';
import {
  migratePortableCase,
  migratePortableState,
} from './portable-migrations';

const appVersion = '0.1.0-alpha.0';
const buildRevision = 'release:0.1.0-alpha.0';

@Injectable({ providedIn: 'root' })
export class PortableCodecService {
  async serializeCase(
    workspace: SessionWorkspace,
    exportedAtLocal: string,
  ): Promise<string> {
    validateWorkspace(workspace);
    const adapterVersions = [
      ...new Set(
        workspace.sourceDocumentRefs.map(
          (source) => `${source.adapterId}@${source.adapterVersion}`,
        ),
      ),
    ].sort();
    const sourceManifestSha256 = await sha256Hex(
      utf8(canonicalStringify(workspace.sourceDocumentRefs)),
    );
    const content = {
      header: caseHeader(),
      manifest: {
        appVersion,
        buildRevision,
        caseSchemaVersion: WORKSPACE_SCHEMA_VERSION,
        taxYear: workspace.taxYear,
        adapterVersions,
        ruleSetVersion: workspace.ruleSetVersion,
        exportedAtLocal,
        sourceManifestSha256,
      },
      workspaceMetadata: {
        caseId: workspace.caseId,
        formYear: workspace.formYear,
        state: workspace.state,
        createdAtLocal: workspace.createdAtLocal,
        updatedAtLocal: exportedAtLocal,
      },
      sourceDocumentRefs: workspace.sourceDocumentRefs,
      rawRecords: workspace.rawRecords,
      canonicalEvents: workspace.canonicalEvents,
      instruments: workspace.instruments,
      taxLots: workspace.taxLots,
      lotAllocations: workspace.lotAllocations,
      transferLinks: workspace.transferLinks,
      reconciliation: workspace.reconciliation,
      exchangeRates: workspace.exchangeRates,
      adjustments: workspace.adjustments,
      scenarios: workspace.calculationScenarios,
      taxDeterminations: workspace.taxDeterminations,
      formMappings: workspace.formMappings,
      brokerComparisons: workspace.brokerComparisons,
      workspaceAudit: [
        ...workspace.workspaceAudit,
        {
          auditId: crypto.randomUUID(),
          actor: 'local-session' as const,
          action: 'case_exported',
          occurredAtLocal: exportedAtLocal,
          reason: null,
        },
      ],
    };
    return canonicalStringify(await withIntegrity(content));
  }

  async deserializeCase(serialized: string): Promise<SessionWorkspace> {
    const parsed = parseJson(serialized);
    await verifyIntegrity(parsed);
    const payload = migratePortableCase(parsed);
    assertCasePayload(payload);
    return toWorkspace(payload);
  }

  async serializeState(
    input: Omit<PortableStatePayload, 'header' | 'integrity'>,
  ): Promise<string> {
    const content = { header: stateHeader(), ...structuredClone(input) };
    assertStateContent(content);
    return canonicalStringify(await withIntegrity(content));
  }

  async deserializeState(serialized: string): Promise<PortableStatePayload> {
    const parsed = parseJson(serialized);
    await verifyIntegrity(parsed);
    const payload = migratePortableState(parsed);
    assertStatePayload(payload);
    return payload;
  }
}

async function withIntegrity<T extends object>(
  content: T,
): Promise<T & { readonly integrity: PortableCasePayload['integrity'] }> {
  const contentSha256 = await sha256Hex(utf8(canonicalStringify(content)));
  return {
    ...content,
    integrity: { algorithm: 'SHA-256', contentSha256 },
  };
}

async function verifyIntegrity(value: unknown): Promise<void> {
  if (!isRecord(value) || !isRecord(value['integrity'])) {
    throw new PortableFileError('INVALID_FILE');
  }
  const expected = value['integrity']['contentSha256'];
  const content = { ...value };
  delete content['integrity'];
  const actual = await sha256Hex(utf8(canonicalStringify(content)));
  if (
    value['integrity']['algorithm'] !== 'SHA-256' ||
    typeof expected !== 'string' ||
    !constantTimeEqual(expected, actual)
  ) {
    throw new PortableFileError('INTEGRITY_MISMATCH');
  }
}

function toWorkspace(payload: PortableCasePayload): SessionWorkspace {
  return {
    schemaVersion: WORKSPACE_SCHEMA_VERSION,
    caseId: payload.workspaceMetadata.caseId,
    taxYear: payload.manifest.taxYear,
    formYear: payload.workspaceMetadata.formYear,
    ruleSetVersion: payload.manifest.ruleSetVersion,
    state: payload.workspaceMetadata.state,
    createdAtLocal: payload.workspaceMetadata.createdAtLocal,
    updatedAtLocal: payload.workspaceMetadata.updatedAtLocal,
    sourceDocumentRefs: payload.sourceDocumentRefs,
    rawRecords: payload.rawRecords,
    canonicalEvents: payload.canonicalEvents,
    instruments: payload.instruments,
    taxLots: payload.taxLots,
    lotAllocations: payload.lotAllocations,
    transferLinks: payload.transferLinks,
    reconciliation: payload.reconciliation,
    exchangeRates: payload.exchangeRates,
    adjustments: payload.adjustments,
    calculationScenarios: payload.scenarios,
    taxDeterminations: payload.taxDeterminations,
    formMappings: payload.formMappings,
    brokerComparisons: payload.brokerComparisons,
    workspaceAudit: payload.workspaceAudit,
  };
}

function caseHeader(): PortableCasePayload['header'] {
  return {
    magic: CASE_MAGIC,
    formatVersion: PORTABLE_FORMAT_VERSION,
    schemaVersion: WORKSPACE_SCHEMA_VERSION,
    payloadKind: 'case',
  };
}

function stateHeader(): PortableStatePayload['header'] {
  return {
    magic: STATE_MAGIC,
    formatVersion: PORTABLE_FORMAT_VERSION,
    schemaVersion: WORKSPACE_SCHEMA_VERSION,
    payloadKind: 'state',
  };
}

function parseJson(serialized: string): unknown {
  try {
    return JSON.parse(serialized);
  } catch {
    throw new PortableFileError('INVALID_FILE');
  }
}

function isRecord(value: unknown): value is Record<string, unknown> {
  return value !== null && typeof value === 'object' && !Array.isArray(value);
}

function constantTimeEqual(left: string, right: string): boolean {
  let difference = left.length ^ right.length;
  const length = Math.max(left.length, right.length);
  for (let index = 0; index < length; index += 1) {
    difference |= (left.charCodeAt(index) || 0) ^ (right.charCodeAt(index) || 0);
  }
  return difference === 0;
}
