/**
 * Purpose: Defines the browser-only, broker-neutral source adapter contract.
 * Boundaries:
 * - Original source content remains in browser memory and adapters contain no fiscal rules or HTTP/database dependencies.
 */
import {
  AdapterCapability,
  CanonicalEvent,
  Instrument,
  RawRecord,
  SourceDocumentRef,
} from '../canonical-model';

export interface AdapterFormat {
  readonly formatId: string;
  readonly versions: readonly string[];
  readonly mediaTypes: readonly string[];
}

export interface AdapterManifest {
  readonly schemaVersion: '1.0.0';
  readonly adapterId: string;
  readonly adapterVersion: string;
  readonly formats: readonly AdapterFormat[];
  readonly capabilities: readonly AdapterCapability[];
  readonly unsupportedCases: readonly string[];
  readonly dataLocality: 'browser-only';
}

export interface AdapterInput {
  readonly content: string;
  readonly contentSha256: string;
  readonly mediaType: string;
}

export interface DetectionResult {
  readonly detected: boolean;
  readonly formatId: string | null;
  readonly formatVersion: string | null;
  readonly reasonCode: string;
}

export interface NormalizationResult {
  readonly events: readonly CanonicalEvent[];
  readonly instruments: readonly Instrument[];
  readonly consumedRawRecordIds: readonly string[];
  readonly unsupportedRecords: readonly RawRecord[];
}

export interface SourceAdapter {
  readonly manifest: AdapterManifest;
  detect(input: AdapterInput): DetectionResult;
  parse(input: AdapterInput, document: SourceDocumentRef): Promise<readonly RawRecord[]>;
  normalize(
    records: readonly RawRecord[],
    document: SourceDocumentRef,
  ): Promise<NormalizationResult>;
}
