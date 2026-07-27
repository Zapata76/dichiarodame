/**
 * Purpose: Composes IBKR Flex detection, parsing, raw preservation, and normalization.
 * Boundaries:
 * - Runs on browser strings only and imports no tax, forms, HTTP, or persistence modules.
 */
import {
  RawRecord,
  SourceDocumentRef,
} from '../../domain/canonical-model';
import {
  AdapterInput,
  DetectionResult,
  NormalizationResult,
  SourceAdapter,
} from '../../domain/ports/source-adapter';
import { canonicalStringify } from '../../domain/serialization/canonical-serialization';
import { detectIbkrFlex } from './ibkr-detector';
import { IBKR_ADAPTER_MANIFEST } from './ibkr-manifest';
import { normalizeIbkrRecords } from './ibkr-normalizer';
import { parseIbkrFlexCsv } from './flex-csv-parser';
import { parseIbkrFlexXml } from './flex-xml-parser';
import { IbkrParseResult } from './ibkr-types';

export interface IbkrParseEvidence {
  readonly records: readonly RawRecord[];
  readonly warnings: readonly string[];
}

export class IbkrSourceAdapter implements SourceAdapter {
  readonly manifest = IBKR_ADAPTER_MANIFEST;

  detect(input: AdapterInput): DetectionResult {
    return detectIbkrFlex(input);
  }

  async parse(
    input: AdapterInput,
    document: SourceDocumentRef,
  ): Promise<readonly RawRecord[]> {
    return (await this.parseWithEvidence(input, document)).records;
  }

  async parseWithEvidence(
    input: AdapterInput,
    document: SourceDocumentRef,
  ): Promise<IbkrParseEvidence> {
    const parsed = this.parseSource(input);
    const records: RawRecord[] = [];
    for (const row of parsed.rows) {
      records.push({
        schemaVersion: '1.0.0',
        recordId: await rawRecordId(row.section, row.fields),
        sourceDocumentId: document.documentId,
        sourceLocator: row.locator,
        adapterId: this.manifest.adapterId,
        adapterVersion: this.manifest.adapterVersion,
        recordType: row.section,
        originalFields: row.fields,
        status: 'normalized',
        warnings: [],
      });
    }
    if (new Set(records.map((record) => record.recordId)).size !== records.length) {
      throw new Error('IBKR_DUPLICATE_SOURCE_RECORD_ID');
    }
    return { records, warnings: parsed.warnings };
  }

  normalize(
    records: readonly RawRecord[],
    document: SourceDocumentRef,
  ): Promise<NormalizationResult> {
    return normalizeIbkrRecords(records, document);
  }

  parseSource(input: AdapterInput): IbkrParseResult {
    const detection = this.detect(input);
    if (!detection.detected) {
      throw new Error(detection.reasonCode);
    }
    return detection.formatId === 'ibkr-flex-xml'
      ? parseIbkrFlexXml(input.content)
      : parseIbkrFlexCsv(input.content);
  }
}

async function rawRecordId(
  section: string,
  fields: Readonly<Record<string, string | null>>,
): Promise<string> {
  const brokerId = first(fields, ['TransactionID', 'TradeID', 'ID']);
  const identity = brokerId === ''
    ? await sha256(canonicalStringify({ section, fields }))
    : brokerId;
  const safeSection = section.replace(/[^A-Za-z0-9._:-]/g, '_').slice(0, 32);
  const safeIdentity = identity.replace(/[^A-Za-z0-9._:-]/g, '_').slice(0, 80);
  return `raw.ibkr.${safeSection}.${safeIdentity}`;
}

function first(
  fields: Readonly<Record<string, string | null>>,
  keys: readonly string[],
): string {
  for (const key of keys) {
    const matching = Object.keys(fields).find(
      (candidate) => candidate.toLowerCase() === key.toLowerCase(),
    );
    if (
      matching !== undefined &&
      fields[matching] !== null &&
      fields[matching] !== ''
    ) {
      return fields[matching] as string;
    }
  }
  return '';
}

async function sha256(value: string): Promise<string> {
  const digest = await crypto.subtle.digest(
    'SHA-256',
    new TextEncoder().encode(value),
  );
  return [...new Uint8Array(digest)]
    .map((item) => item.toString(16).padStart(2, '0'))
    .join('');
}
