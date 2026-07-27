/**
 * Purpose: Verifies browser-worker hashing, format controls, encoding, and responsiveness.
 * Boundaries:
 * - Uses only synthetic transferable bytes with no original filenames or network calls.
 */
import {
  SYNTHETIC_IBKR_CSV,
  SYNTHETIC_IBKR_XML,
} from '../../adapters/ibkr/ibkr-test-data';
import { processIntakeRequest } from './intake-processor';
import { IntakeRequest } from './intake-types';
import { zip } from './zip-test-builder';

describe('processIntakeRequest', () => {
  it('hashes and normalizes IBKR CSV and XML entirely in memory', async () => {
    const csv = await processIntakeRequest(request(SYNTHETIC_IBKR_CSV, 'csv', 'text/csv'));
    const xml = await processIntakeRequest(
      request(SYNTHETIC_IBKR_XML, 'xml', 'application/xml'),
    );

    expect(csv).toMatchObject({
      requestId: 'request-1',
      formatId: 'ibkr-flex-csv',
      role: 'activity',
    });
    expect(csv.document.contentSha256).toMatch(/^[a-f0-9]{64}$/);
    expect(csv.events).toHaveLength(10);
    expect(csv.unsupportedRecords).toHaveLength(1);
    expect(xml.formatId).toBe('ibkr-flex-xml');
    expect(xml.records.length).toBeGreaterThan(2);
  });

  it('never invokes a network primitive while processing original content', async () => {
    const network = vi.fn(() => {
      throw new Error('NETWORK_BOUNDARY_VIOLATION');
    });
    vi.stubGlobal('fetch', network);
    try {
      await expect(
        processIntakeRequest(request(SYNTHETIC_IBKR_CSV, 'csv', 'text/csv')),
      ).resolves.toMatchObject({ formatId: 'ibkr-flex-csv' });
      expect(network).not.toHaveBeenCalled();
    } finally {
      vi.unstubAllGlobals();
    }
  });

  it.each([
    ['unknown extension', 'hello', 'txt', 'text/plain', 'FILE_EXTENSION_UNSUPPORTED'],
    ['media mismatch', SYNTHETIC_IBKR_CSV, 'csv', 'application/pdf', 'FILE_MEDIA_TYPE_MISMATCH'],
    ['magic mismatch', '%PDF-1.7', 'csv', 'text/csv', 'FILE_MAGIC_MISMATCH'],
    ['PDF control source', '%PDF-1.7', 'pdf', 'application/pdf', 'PDF_CONTROL_ONLY_NOT_SUPPORTED'],
    ['hostile XML', '<!DOCTYPE x><FlexQueryResponse><FlexStatement /></FlexQueryResponse>', 'xml', 'application/xml', 'XML_DTD_OR_ENTITY_FORBIDDEN'],
  ])('rejects %s with a stable code', async (_label, content, extension, type, code) => {
    await expect(
      processIntakeRequest(request(content, extension, type)),
    ).rejects.toMatchObject({ code });
  });

  it('recognizes UTF-16LE input and records the local decoding warning', async () => {
    const source = '\uFEFF' + [
      '"OpenPositions","Header","TransactionID","ReportDate","Quantity","Currency"',
      '"OpenPositions","Data","P1","2025-12-31","1","EUR"',
    ].join('\n');
    const encoded = new Uint8Array(source.length * 2);
    [...source].forEach((character, index) => {
      const code = character.charCodeAt(0);
      encoded[index * 2] = code & 0xff;
      encoded[index * 2 + 1] = code >> 8;
    });

    const outcome = await processIntakeRequest({
      requestId: 'request-1',
      bytes: encoded.buffer,
      extension: 'csv',
      declaredMediaType: 'text/csv',
    });

    expect(outcome.role).toBe('positions');
    expect(outcome.warnings).toContain('SOURCE_ENCODING_UTF16LE');
  });

  it('preserves readable parser warnings without storing source content', async () => {
    const source = [
      '"OpenPositions","Header","TransactionID","ReportDate","Quantity","Currency"',
      'ignored-local-row',
      '"OpenPositions","Data","P1","2025-12-31","1","EUR"',
    ].join('\n');
    const outcome = await processIntakeRequest(
      request(source, 'csv', 'text/csv'),
    );

    expect(outcome.warnings).toContain('CSV_ROW_IGNORED:2');
    expect(JSON.stringify(outcome.warnings)).not.toContain('ignored-local-row');
  });

  it('inspects safe ZIP structure before returning the readable MVP exclusion', async () => {
    const bytes = zip([{ name: 'report.csv', compressed: 20, raw: 100 }]);
    await expect(
      processIntakeRequest({
        requestId: 'request-1',
        bytes: bytes.buffer,
        extension: 'zip',
        declaredMediaType: 'application/zip',
      }),
    ).rejects.toMatchObject({ code: 'ZIP_SAFE_BUT_EXTRACTION_NOT_SUPPORTED' });
  });

  it('blocks malicious ZIP metadata before any extraction', async () => {
    const bytes = zip([{ name: '../escape.csv', compressed: 20, raw: 100 }]);
    await expect(
      processIntakeRequest({
        requestId: 'request-1',
        bytes: bytes.buffer,
        extension: 'zip',
        declaredMediaType: 'application/zip',
      }),
    ).rejects.toMatchObject({ code: 'ZIP_PATH_OR_RECURSION_FORBIDDEN' });
  });

  it('normalizes a large worker payload within a generous responsiveness budget', async () => {
    const header =
      '"Trades","Header","TransactionID","TradeDate","Quantity","Proceeds","Currency"';
    const rows = Array.from(
      { length: 2_000 },
      (_item, index) =>
        `"Trades","Data","PERF-${index}","2025-01-10","1","-10.00","EUR"`,
    );
    const outcome = await processIntakeRequest(
      request([header, ...rows].join('\n'), 'csv', 'text/csv'),
    );

    expect(outcome.events).toHaveLength(2_000);
    expect(outcome.elapsedMilliseconds).toBeLessThan(5_000);
  }, 10_000);
});

function request(
  content: string,
  extension: string,
  declaredMediaType: string,
): IntakeRequest {
  return {
    requestId: 'request-1',
    bytes: Uint8Array.from(new TextEncoder().encode(content)).buffer,
    extension,
    declaredMediaType,
  };
}
