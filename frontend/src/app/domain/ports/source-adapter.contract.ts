/**
 * Purpose: Executes reusable behavioral assertions for any SourceAdapter.
 * Boundaries:
 * - Uses only synthetic in-memory input and never sends source content over the network.
 */
import { DomainError } from '../errors/domain-error';
import { SourceDocumentRef } from '../canonical-model';
import { AdapterInput, SourceAdapter } from './source-adapter';

export interface AdapterContractEvidence {
  readonly detectedFormat: string;
  readonly parsedRecordCount: number;
  readonly normalizedEventCount: number;
  readonly unsupportedRecordCount: number;
}

export async function verifySourceAdapterContract(
  adapter: SourceAdapter,
  input: AdapterInput,
  document: SourceDocumentRef,
): Promise<AdapterContractEvidence> {
  if (adapter.manifest.dataLocality !== 'browser-only') {
    throw violation('manifest', 'browser-only data locality');
  }
  if (adapter.manifest.capabilities.length === 0) {
    throw violation('manifest', 'at least one declared capability');
  }
  const detection = adapter.detect(input);
  if (!detection.detected || detection.formatId === null) {
    throw violation('detection', 'synthetic supported input detected');
  }
  const records = await adapter.parse(input, document);
  if (records.length === 0) {
    throw violation('parse', 'at least one explicit raw record');
  }
  const normalization = await adapter.normalize(records, document);
  const recordIds = new Set(records.map((record) => record.recordId));
  if (recordIds.size !== records.length) {
    throw violation('parse', 'unique raw record identifiers');
  }
  const normalizedIds = new Set(
    normalization.events.map((event) => event.source.rawRecordId),
  );
  if (
    new Set(normalization.events.map((event) => event.eventId)).size !==
    normalization.events.length
  ) {
    throw violation('normalize', 'unique canonical event identifiers');
  }
  if (
    new Set(normalization.instruments.map((item) => item.instrumentId)).size !==
    normalization.instruments.length
  ) {
    throw violation('normalize', 'unique canonical instrument identifiers');
  }
  const unsupportedIds = new Set(
    normalization.unsupportedRecords.map((record) => record.recordId),
  );
  const consumedIds = new Set(normalization.consumedRawRecordIds);
  const outputIds = [...normalizedIds, ...consumedIds, ...unsupportedIds];
  if (outputIds.some((recordId) => !recordIds.has(recordId))) {
    throw violation('normalize', 'outputs reference parsed raw records');
  }
  if (
    [...recordIds].some(
      (recordId) =>
        !normalizedIds.has(recordId) &&
        !consumedIds.has(recordId) &&
        !unsupportedIds.has(recordId),
    )
  ) {
    throw violation('normalize', 'every record explicitly accounted for');
  }
  if (
    [...unsupportedIds].some(
      (recordId) => normalizedIds.has(recordId) || consumedIds.has(recordId),
    ) ||
    [...consumedIds].some((recordId) => normalizedIds.has(recordId))
  ) {
    throw violation('normalize', 'record is not both normalized and unsupported');
  }
  if (
    normalization.unsupportedRecords.some(
      (record) => record.status !== 'unsupported',
    )
  ) {
    throw violation('unsupported', 'explicit unsupported status');
  }
  return {
    detectedFormat: detection.formatId,
    parsedRecordCount: records.length,
    normalizedEventCount: normalization.events.length,
    unsupportedRecordCount: normalization.unsupportedRecords.length,
  };
}

function violation(field: string, invariant: string): DomainError {
  return new DomainError(
    'ADAPTER_CONTRACT_VIOLATION',
    'A source adapter contract invariant was violated.',
    { field, invariant },
  );
}
