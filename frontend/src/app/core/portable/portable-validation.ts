/**
 * Purpose: Applies pure portable schema migrations and strict runtime shape checks.
 * Boundaries:
 * - Never mutates the supplied object and performs no cryptography or I/O.
 */
import { canonicalStringify } from '../../domain/serialization/canonical-serialization';
import {
  SessionWorkspace,
  WORKSPACE_STATES,
  WORKSPACE_SCHEMA_VERSION,
} from '../workspace/workspace-model';
import { PortableFileError } from './portable-file-error';
import {
  CASE_MAGIC,
  PORTABLE_FORMAT_VERSION,
  PortableCasePayload,
  PortableStatePayload,
  STATE_MAGIC,
} from './portable-types';
export function assertCasePayload(
  value: unknown,
): asserts value is PortableCasePayload {
  if (!isRecord(value)) {
    throw new PortableFileError('INVALID_FILE');
  }
  assertExactKeys(value, caseKeys);
  assertHeader(value['header'], 'case');
  if (
    !isRecord(value['manifest']) ||
    !isRecord(value['workspaceMetadata']) ||
    !isRecord(value['integrity'])
  ) {
    throw new PortableFileError('INVALID_FILE');
  }
  assertExactKeys(value['integrity'], ['algorithm', 'contentSha256']);
  assertManifest(value['manifest']);
  assertMetadata(value['workspaceMetadata']);
  for (const key of caseArrayKeys) {
    if (!Array.isArray(value[key])) {
      throw new PortableFileError('INVALID_FILE');
    }
  }
  assertAudit(value['workspaceAudit']);
  assertWorkspaceRecords(value, [
    'reconciliation',
    'exchangeRates',
    'formMappings',
    'brokerComparisons',
  ]);
  rejectForbiddenKeys(value);
}

export function assertStatePayload(
  value: unknown,
): asserts value is PortableStatePayload {
  if (!isRecord(value)) {
    throw new PortableFileError('INVALID_FILE');
  }
  assertExactKeys(value, stateKeys);
  assertStateContent(value, true);
  if (!isRecord(value['integrity'])) {
    throw new PortableFileError('INVALID_FILE');
  }
  assertExactKeys(value['integrity'], ['algorithm', 'contentSha256']);
}

export function assertStateContent(value: Record<string, unknown>, includesIntegrity = false): void {
  assertExactKeys(value, includesIntegrity ? stateKeys : stateContentKeys);
  assertHeader(value['header'], 'state');
  assertYear(value['taxYear']);
  if (
    !isSha256(value['sourceCaseManifestHash']) ||
    !isNonEmpty(value['ruleSetReference'])
  ) {
    throw new PortableFileError('INVALID_FILE');
  }
  for (const key of stateArrayKeys) {
    if (!Array.isArray(value[key])) {
      throw new PortableFileError('INVALID_FILE');
    }
  }
  assertWorkspaceRecords(value, [
    'openPositions',
    'cashCarryForward',
    'unusedCapitalLosses',
    'rwOpeningValues',
    'unsupportedItemsToCarry',
  ]);
  rejectForbiddenKeys(value);
}
export function validateWorkspace(workspace: SessionWorkspace): void {
  assertYear(workspace.taxYear);
  assertYear(workspace.formYear);
  if (
    workspace.schemaVersion !== WORKSPACE_SCHEMA_VERSION ||
    workspace.caseId === '' ||
    workspace.ruleSetVersion === ''
  ) {
    throw new PortableFileError('INVALID_FILE');
  }
}
function assertManifest(value: Record<string, unknown>): void {
  assertExactKeys(value, [
    'appVersion',
    'buildRevision',
    'caseSchemaVersion',
    'taxYear',
    'adapterVersions',
    'ruleSetVersion',
    'exportedAtLocal',
    'sourceManifestSha256',
  ]);
  const array = value['adapterVersions'];
  if (
    !isNonEmpty(value['appVersion']) ||
    !isNonEmpty(value['buildRevision']) ||
    value['caseSchemaVersion'] !== WORKSPACE_SCHEMA_VERSION ||
    !Array.isArray(array) ||
    !array.every(isNonEmpty) ||
    !isNonEmpty(value['ruleSetVersion']) ||
    !isTimestamp(value['exportedAtLocal']) ||
    !isSha256(value['sourceManifestSha256'])
  ) {
    throw new PortableFileError('INVALID_FILE');
  }
  assertYear(value['taxYear']);
}
function assertMetadata(value: Record<string, unknown>): void {
  assertExactKeys(value, [
    'caseId',
    'formYear',
    'state',
    'createdAtLocal',
    'updatedAtLocal',
  ]);
  if (
    !isNonEmpty(value['caseId']) ||
    !WORKSPACE_STATES.includes(value['state'] as never) ||
    !isTimestamp(value['createdAtLocal']) ||
    !isTimestamp(value['updatedAtLocal'])
  ) {
    throw new PortableFileError('INVALID_FILE');
  }
  assertYear(value['formYear']);
}
function assertHeader(value: unknown, kind: 'case' | 'state'): void {
  if (
    !isRecord(value) ||
    !hasExactKeys(value, [
      'magic',
      'formatVersion',
      'schemaVersion',
      'payloadKind',
    ]) ||
    value['magic'] !== (kind === 'case' ? CASE_MAGIC : STATE_MAGIC) ||
    value['formatVersion'] !== PORTABLE_FORMAT_VERSION ||
    value['schemaVersion'] !== WORKSPACE_SCHEMA_VERSION ||
    value['payloadKind'] !== kind
  ) {
    throw new PortableFileError('INVALID_FILE');
  }
}

function assertAudit(value: unknown): void {
  if (!Array.isArray(value)) {
    throw new PortableFileError('INVALID_FILE');
  }
  for (const item of value) {
    if (
      !isRecord(item) ||
      !hasExactKeys(item, [
        'auditId',
        'actor',
        'action',
        'occurredAtLocal',
        'reason',
      ]) ||
      !isNonEmpty(item['auditId']) ||
      item['actor'] !== 'local-session' ||
      !isNonEmpty(item['action']) ||
      !isTimestamp(item['occurredAtLocal']) ||
      !(item['reason'] === null || typeof item['reason'] === 'string')
    ) {
      throw new PortableFileError('INVALID_FILE');
    }
  }
}

function assertWorkspaceRecords(
  value: Record<string, unknown>,
  keys: readonly string[],
): void {
  for (const key of keys) {
    const items = value[key];
    if (
      !Array.isArray(items) ||
      items.some(
        (item) =>
          !isRecord(item) ||
          Object.values(item).some(
            (nested) =>
              nested !== null &&
              typeof nested !== 'string' &&
              typeof nested !== 'boolean',
          ),
      )
    ) {
      throw new PortableFileError('INVALID_FILE');
    }
  }
}

function assertExactKeys(
  value: Record<string, unknown>,
  expected: readonly string[],
): void {
  const actual = Object.keys(value).sort();
  if (canonicalStringify(actual) !== canonicalStringify([...expected].sort())) {
    throw new PortableFileError('INVALID_FILE');
  }
}

function hasExactKeys(
  value: Record<string, unknown>,
  expected: readonly string[],
): boolean {
  const actual = Object.keys(value).sort();
  const sortedExpected = [...expected].sort();
  return (
    actual.length === sortedExpected.length &&
    actual.every((key, index) => key === sortedExpected[index])
  );
}

function rejectForbiddenKeys(value: unknown): void {
  if (Array.isArray(value)) {
    value.forEach(rejectForbiddenKeys);
  } else if (isRecord(value)) {
    for (const [key, nested] of Object.entries(value)) {
      if (/^(?:fileBytes|filePath|originalFileBytes|passphrase)$/i.test(key)) {
        throw new PortableFileError('INVALID_FILE');
      }
      rejectForbiddenKeys(nested);
    }
  }
}

function isRecord(value: unknown): value is Record<string, unknown> {
  return value !== null && typeof value === 'object' && !Array.isArray(value);
}

function assertYear(value: unknown): void {
  if (typeof value !== 'string' || !/^\d{4}$/.test(value)) {
    throw new PortableFileError('INVALID_FILE');
  }
}

function isSha256(value: unknown): boolean {
  return typeof value === 'string' && /^[a-f0-9]{64}$/.test(value);
}

function isTimestamp(value: unknown): boolean {
  return (
    typeof value === 'string' &&
    /^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:Z|[+-]\d{2}:\d{2})$/.test(value)
  );
}

function isNonEmpty(value: unknown): value is string {
  return typeof value === 'string' && value.trim() !== '';
}

const caseArrayKeys = [
  'sourceDocumentRefs',
  'rawRecords',
  'canonicalEvents',
  'instruments',
  'taxLots',
  'lotAllocations',
  'transferLinks',
  'reconciliation',
  'exchangeRates',
  'adjustments',
  'scenarios',
  'taxDeterminations',
  'formMappings',
  'brokerComparisons',
  'workspaceAudit',
] as const;

const caseKeys = [
  'header',
  'manifest',
  'workspaceMetadata',
  ...caseArrayKeys,
  'integrity',
] as const;

const stateArrayKeys = [
  'openTaxLots',
  'openPositions',
  'cashCarryForward',
  'unusedCapitalLosses',
  'rwOpeningValues',
  'pendingTransfers',
  'unsupportedItemsToCarry',
] as const;

const stateKeys = [
  'header',
  'sourceCaseManifestHash',
  'taxYear',
  ...stateArrayKeys,
  'ruleSetReference',
  'integrity',
] as const;

const stateContentKeys = stateKeys.filter((key) => key !== 'integrity');
