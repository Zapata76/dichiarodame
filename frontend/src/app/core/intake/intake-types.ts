/**
 * Purpose: Defines browser-worker messages and normalized local intake outcomes.
 * Boundaries:
 * - Requests omit original filenames and outcomes contain no file bytes or network fields.
 */
import {
  CanonicalEvent,
  DocumentRole,
  Instrument,
  RawRecord,
  SourceDocumentRef,
} from '../../domain/canonical-model';

export const MAXIMUM_SOURCE_BYTES = 25 * 1024 * 1024;

export interface IntakeRequest {
  readonly requestId: string;
  readonly bytes: ArrayBuffer;
  readonly extension: string;
  readonly declaredMediaType: string;
}

export interface IntakeOutcome {
  readonly requestId: string;
  readonly document: SourceDocumentRef;
  readonly records: readonly RawRecord[];
  readonly events: readonly CanonicalEvent[];
  readonly instruments: readonly Instrument[];
  readonly unsupportedRecords: readonly RawRecord[];
  readonly formatId: string;
  readonly formatVersion: string;
  readonly role: DocumentRole;
  readonly warnings: readonly string[];
  readonly elapsedMilliseconds: number;
}

export interface IntakeFailure {
  readonly requestId: string;
  readonly errorCode: string;
}

export type IntakeWorkerResponse =
  | { readonly ok: true; readonly outcome: IntakeOutcome }
  | { readonly ok: false; readonly failure: IntakeFailure };
