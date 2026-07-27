/**
 * Purpose: Hashes, validates, detects, parses, and normalizes one local source in worker memory.
 * Responsibilities:
 * - Hash before parsing and reject mismatched or hostile formats.
 * Boundaries:
 * - Performs no network, persistence, tax calculation, or filename handling.
 */
import { IbkrSourceAdapter } from '../../adapters/ibkr/ibkr-source-adapter';
import { assertIbkrXmlSafePrelude } from '../../adapters/ibkr/flex-xml-parser';
import {
  DocumentRole,
  SourceDocumentRef,
} from '../../domain/canonical-model';
import { canonicalStringify } from '../../domain/serialization/canonical-serialization';
import { IntakeError } from './intake-error';
import {
  IntakeOutcome,
  IntakeRequest,
  MAXIMUM_SOURCE_BYTES,
} from './intake-types';
import { inspectZip } from './zip-safety';

export async function processIntakeRequest(
  request: IntakeRequest,
): Promise<IntakeOutcome> {
  const started = performance.now();
  const bytes = new Uint8Array(request.bytes);
  const contentSha256 = await sha256(bytes);
  validateSizeAndKind(bytes, request.extension, request.declaredMediaType);
  if (request.extension === 'zip') {
    inspectZip(bytes);
    throw new IntakeError('ZIP_SAFE_BUT_EXTRACTION_NOT_SUPPORTED');
  }
  if (request.extension === 'pdf') {
    throw new IntakeError('PDF_CONTROL_ONLY_NOT_SUPPORTED');
  }
  const decoded = decodeText(bytes);
  if (request.extension === 'xml') {
    try {
      assertIbkrXmlSafePrelude(decoded.content);
    } catch (error) {
      throw intakeParserError(error);
    }
  }
  const adapter = new IbkrSourceAdapter();
  const input = {
    content: decoded.content,
    contentSha256,
    mediaType: request.declaredMediaType || mediaTypeFor(request.extension),
  };
  const detection = adapter.detect(input);
  if (!detection.detected || detection.formatId === null) {
    throw new IntakeError(detection.reasonCode);
  }
  const initialDocument = documentFor(contentSha256, 'activity');
  const parsed = await adapter.parseWithEvidence(input, initialDocument);
  const records = parsed.records;
  const role = roleFor(records.map((record) => record.recordType));
  const document = documentFor(contentSha256, role);
  const normalization = await adapter.normalize(records, document);
  return {
    requestId: request.requestId,
    document,
    records,
    events: normalization.events,
    instruments: normalization.instruments,
    unsupportedRecords: normalization.unsupportedRecords,
    formatId: detection.formatId,
    formatVersion: detection.formatVersion ?? 'flex-v1',
    role,
    warnings: [
      ...(decoded.warning === null ? [] : [decoded.warning]),
      ...parsed.warnings,
    ],
    elapsedMilliseconds: performance.now() - started,
  };
}

function validateSizeAndKind(
  bytes: Uint8Array,
  extension: string,
  declaredMediaType: string,
): void {
  if (bytes.length === 0 || bytes.length > MAXIMUM_SOURCE_BYTES) {
    throw new IntakeError('FILE_SIZE_LIMIT');
  }
  if (!['csv', 'xml', 'zip', 'pdf'].includes(extension)) {
    throw new IntakeError('FILE_EXTENSION_UNSUPPORTED');
  }
  const allowed = mediaTypesFor(extension);
  const normalizedMediaType = declaredMediaType.split(';', 1)[0].toLowerCase();
  if (
    normalizedMediaType !== '' &&
    normalizedMediaType !== 'application/octet-stream' &&
    !allowed.includes(normalizedMediaType)
  ) {
    throw new IntakeError('FILE_MEDIA_TYPE_MISMATCH');
  }
  const signature = String.fromCharCode(...bytes.subarray(0, 5));
  const textPrefix = prefixWithoutBom(bytes);
  const utf16 =
    (bytes[0] === 0xff && bytes[1] === 0xfe) ||
    (bytes[0] === 0xfe && bytes[1] === 0xff);
  const matches =
    (extension === 'zip' && signature.startsWith('PK')) ||
    (extension === 'pdf' && signature === '%PDF-') ||
    (extension === 'xml' && textPrefix.startsWith('<')) ||
    (extension === 'csv' &&
      !signature.startsWith('PK') &&
      signature !== '%PDF-' &&
      !textPrefix.startsWith('<') &&
      (utf16 || !bytes.subarray(0, 512).includes(0)));
  if (!matches) {
    throw new IntakeError('FILE_MAGIC_MISMATCH');
  }
}

function decodeText(bytes: Uint8Array): {
  readonly content: string;
  readonly warning: string | null;
} {
  if (bytes[0] === 0xff && bytes[1] === 0xfe) {
    return {
      content: new TextDecoder('utf-16le', { fatal: true }).decode(bytes),
      warning: 'SOURCE_ENCODING_UTF16LE',
    };
  }
  if (bytes[0] === 0xfe && bytes[1] === 0xff) {
    const swapped = bytes.slice(2);
    for (let index = 0; index + 1 < swapped.length; index += 2) {
      [swapped[index], swapped[index + 1]] = [swapped[index + 1], swapped[index]];
    }
    return {
      content: new TextDecoder('utf-16le', { fatal: true }).decode(swapped),
      warning: 'SOURCE_ENCODING_UTF16BE',
    };
  }
  try {
    return {
      content: new TextDecoder('utf-8', { fatal: true }).decode(bytes),
      warning: null,
    };
  } catch {
    return {
      content: new TextDecoder('windows-1252', { fatal: true }).decode(bytes),
      warning: 'SOURCE_ENCODING_WINDOWS_1252',
    };
  }
}

function prefixWithoutBom(bytes: Uint8Array): string {
  try {
    if (bytes[0] === 0xff && bytes[1] === 0xfe) {
      return new TextDecoder('utf-16le')
        .decode(bytes.subarray(2, 256))
        .trimStart();
    }
    if (bytes[0] === 0xfe && bytes[1] === 0xff) {
      const swapped = bytes.slice(2, 256);
      for (let index = 0; index + 1 < swapped.length; index += 2) {
        [swapped[index], swapped[index + 1]] = [swapped[index + 1], swapped[index]];
      }
      return new TextDecoder('utf-16le').decode(swapped).trimStart();
    }
    return new TextDecoder('utf-8')
      .decode(bytes.subarray(0, 256))
      .replace(/^\uFEFF/, '')
      .trimStart();
  } catch {
    return '';
  }
}

function roleFor(types: readonly string[]): DocumentRole {
  const unique = new Set(types);
  if ([...unique].every((type) => type === 'OpenPositions')) {
    return 'positions';
  }
  if ([...unique].every((type) => type === 'CashTransactions')) {
    return 'cash';
  }
  return 'activity';
}

function documentFor(hash: string, role: DocumentRole): SourceDocumentRef {
  return {
    schemaVersion: '1.0.0',
    documentId: `doc.ibkr.${hash.slice(0, 32)}`,
    contentSha256: hash,
    role,
    adapterId: 'ibkr-flex',
    adapterVersion: '1.0.0',
  };
}

async function sha256(bytes: Uint8Array): Promise<string> {
  const digest = await crypto.subtle.digest('SHA-256', Uint8Array.from(bytes).buffer);
  return [...new Uint8Array(digest)]
    .map((item) => item.toString(16).padStart(2, '0'))
    .join('');
}

function mediaTypesFor(extension: string): readonly string[] {
  const values: Readonly<Record<string, readonly string[]>> = {
    csv: ['text/csv', 'text/plain', 'application/vnd.ms-excel'],
    xml: ['application/xml', 'text/xml'],
    zip: ['application/zip', 'application/x-zip-compressed'],
    pdf: ['application/pdf'],
  };
  return values[extension] ?? [];
}

function mediaTypeFor(extension: string): string {
  return mediaTypesFor(extension)[0] ?? 'application/octet-stream';
}

export function intakeSemanticHash(outcome: IntakeOutcome): string {
  return canonicalStringify({
    document: outcome.document,
    records: outcome.records,
    events: outcome.events,
    instruments: outcome.instruments,
  });
}

function intakeParserError(error: unknown): IntakeError {
  const message = error instanceof Error ? error.message : '';
  const code = /^[A-Z0-9_.:-]{1,120}$/.test(message)
    ? message.split(':', 1)[0]
    : 'FILE_PROCESSING_FAILED';
  return new IntakeError(code);
}
