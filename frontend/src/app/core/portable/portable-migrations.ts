/**
 * Purpose: Migrates supported legacy portable payload shapes without mutating their source.
 * Boundaries:
 * - Contains no validation side effects, cryptography, I/O, or application state.
 */
import { WORKSPACE_SCHEMA_VERSION } from '../workspace/workspace-model';
import { PortableFileError } from './portable-file-error';

export function migratePortableCase(value: unknown): unknown {
  const copy = structuredClone(value);
  if (!isRecord(copy) || !isRecord(copy['header'])) {
    throw new PortableFileError('INVALID_FILE');
  }
  const version = copy['header']['schemaVersion'];
  if (version === WORKSPACE_SCHEMA_VERSION) {
    return copy;
  }
  if (version !== '0.9.0' || !isRecord(copy['caseMetadata'])) {
    throw new PortableFileError('FUTURE_VERSION');
  }
  copy['header'] = { ...copy['header'], schemaVersion: WORKSPACE_SCHEMA_VERSION };
  if (isRecord(copy['manifest'])) {
    copy['manifest'] = {
      ...copy['manifest'],
      caseSchemaVersion: WORKSPACE_SCHEMA_VERSION,
    };
  }
  copy['workspaceMetadata'] = copy['caseMetadata'];
  delete copy['caseMetadata'];
  copy['workspaceAudit'] ??= [];
  return copy;
}

export function migratePortableState(value: unknown): unknown {
  const copy = structuredClone(value);
  if (!isRecord(copy) || !isRecord(copy['header'])) {
    throw new PortableFileError('INVALID_FILE');
  }
  const version = copy['header']['schemaVersion'];
  if (version === WORKSPACE_SCHEMA_VERSION) {
    return copy;
  }
  if (version !== '0.9.0') {
    throw new PortableFileError('FUTURE_VERSION');
  }
  copy['header'] = { ...copy['header'], schemaVersion: WORKSPACE_SCHEMA_VERSION };
  copy['unsupportedItemsToCarry'] ??= [];
  return copy;
}

function isRecord(value: unknown): value is Record<string, unknown> {
  return value !== null && typeof value === 'object' && !Array.isArray(value);
}
