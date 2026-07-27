/**
 * Purpose: Verifies IBKR detection, hostile parsing, canonical mapping, and adapter contract.
 * Boundaries:
 * - Exercises only synthetic in-memory reports and performs no network or tax work.
 */
import { SourceDocumentRef } from '../../domain/canonical-model';
import { AdapterInput } from '../../domain/ports/source-adapter';
import { verifySourceAdapterContract } from '../../domain/ports/source-adapter.contract';
import manifestFixture from '../../../../../shared/fixtures/synthetic/ibkr-source-adapter-manifest.json';
import { parseIbkrFlexCsv } from './flex-csv-parser';
import { parseIbkrFlexXml } from './flex-xml-parser';
import { IbkrSourceAdapter } from './ibkr-source-adapter';
import {
  SYNTHETIC_HASH,
  SYNTHETIC_IBKR_CSV,
  SYNTHETIC_IBKR_XML,
} from './ibkr-test-data';

describe('IbkrSourceAdapter', () => {
  const adapter = new IbkrSourceAdapter();
  const document: SourceDocumentRef = {
    schemaVersion: '1.0.0',
    documentId: 'doc.synthetic.ibkr',
    contentSha256: SYNTHETIC_HASH,
    role: 'activity',
    adapterId: 'ibkr-flex',
    adapterVersion: '1.0.0',
  };

  it('detects reviewed CSV and XML structures without claiming unknown text', () => {
    expect(adapter.manifest).toEqual(manifestFixture);
    expect(adapter.detect(input(SYNTHETIC_IBKR_CSV, 'text/csv')).formatId)
      .toBe('ibkr-flex-csv');
    expect(adapter.detect(input(SYNTHETIC_IBKR_XML, 'application/xml')).formatId)
      .toBe('ibkr-flex-xml');
    expect(adapter.detect(input('account,amount\nx,1', 'text/csv'))).toMatchObject({
      detected: false,
      reasonCode: 'UNSUPPORTED_SOURCE_FORMAT',
    });
  });

  it('satisfies the reusable contract and exposes unsupported records', async () => {
    const evidence = await verifySourceAdapterContract(
      adapter,
      input(SYNTHETIC_IBKR_CSV, 'text/csv'),
      document,
    );

    expect(evidence).toMatchObject({
      detectedFormat: 'ibkr-flex-csv',
      unsupportedRecordCount: 1,
    });
    expect(evidence.parsedRecordCount).toBeGreaterThan(10);
    expect(evidence.normalizedEventCount).toBe(10);
  });

  it('maps every MVP event family and prefers ISIN to CONID and ticker', async () => {
    const records = await adapter.parse(
      input(SYNTHETIC_IBKR_CSV, 'text/csv'),
      document,
    );
    const result = await adapter.normalize(records, document);

    expect(new Set(result.events.map((event) => event.eventType))).toEqual(
      new Set([
        'trade',
        'dividend',
        'withholding_tax',
        'interest',
        'fee',
        'cash_movement',
        'fx_conversion',
        'transfer_in',
        'position_snapshot',
        'corporate_action',
      ]),
    );
    expect(result.instruments).toContainEqual(
      expect.objectContaining({
        identifierType: 'isin',
        identifierValue: 'XS0000000100',
      }),
    );
    expect(
      result.events.find((event) => event.eventType === 'dividend')?.instrumentId,
    ).toBe('instrument.ibkr.isin.XS0000000100');
    expect(result.unsupportedRecords[0]).toMatchObject({
      status: 'unsupported',
      warnings: ['IBKR_CORPORATE_ACTION_UNSUPPORTED'],
    });
  });

  it('keeps event identities stable across overlapping source documents', async () => {
    const records = await adapter.parse(
      input(SYNTHETIC_IBKR_CSV, 'text/csv'),
      document,
    );
    const secondDocument = {
      ...document,
      documentId: 'doc.synthetic.overlap',
      contentSha256: 'b'.repeat(64),
    };
    const secondRecords = await adapter.parse(
      input(SYNTHETIC_IBKR_CSV, 'text/csv'),
      secondDocument,
    );
    const first = await adapter.normalize(records, document);
    const second = await adapter.normalize(secondRecords, secondDocument);

    expect(second.events.map((event) => event.eventId)).toEqual(
      first.events.map((event) => event.eventId),
    );
    expect(second.events[0]?.fingerprint).not.toBe(first.events[0]?.fingerprint);
  });
});

describe('IBKR structured parsers', () => {
  it('handles BOM, semicolon locale decimals, and quoted multiline cells', () => {
    const parsed = parseIbkrFlexCsv(
      '\uFEFF"Trades";"Header";"TransactionID";"Quantity";"Proceeds";"Currency";"Description"\n' +
        '"Trades";"Data";"T1";"1,5";"(1.234,50)";"EUR";"line one\nline two"',
    );

    expect(parsed.rows[0]?.fields).toMatchObject({
      Quantity: '1,5',
      Proceeds: '(1.234,50)',
      Description: 'line one\nline two',
    });
  });

  it.each([
    ['data before header', '"Trades","Data","T1"', 'CSV_DATA_BEFORE_HEADER'],
    [
      'duplicate header',
      '"Trades","Header","ID","ID"\n"Trades","Data","1","2"',
      'CSV_INVALID_HEADER',
    ],
    [
      'unclosed quote',
      '"Trades","Header","ID"\n"Trades","Data","open',
      'CSV_UNCLOSED_QUOTE',
    ],
    [
      'characters after closing quote',
      '"Trades","Header","ID"\n"Trades","Data","T1"x',
      'CSV_CHARACTERS_AFTER_QUOTE',
    ],
    [
      'quote in an unquoted cell',
      '"Trades","Header","ID"\n"Trades","Data",T"1',
      'CSV_UNEXPECTED_QUOTE',
    ],
  ])('blocks malformed CSV: %s', (_label, source, code) => {
    expect(() => parseIbkrFlexCsv(source)).toThrow(code);
  });

  it('decodes safe XML attributes', () => {
    const parsed = parseIbkrFlexXml(
      '<FlexQueryResponse><FlexStatement>' +
        '<Trade transactionID="T1" description="A &amp; B" />' +
        '</FlexStatement></FlexQueryResponse>',
    );

    expect(parsed.rows[0]?.fields['description']).toBe('A & B');
  });

  it.each([
    [
      'DTD',
      '<!DOCTYPE x><FlexQueryResponse><FlexStatement /></FlexQueryResponse>',
      'XML_DTD_OR_ENTITY_FORBIDDEN',
    ],
    [
      'unknown entity',
      '<FlexQueryResponse><FlexStatement><Trade id="&boom;" /></FlexStatement></FlexQueryResponse>',
      'XML_UNKNOWN_ENTITY',
    ],
    [
      'duplicate attribute',
      '<FlexQueryResponse><FlexStatement><Trade id="1" id="2" /></FlexStatement></FlexQueryResponse>',
      'XML_DUPLICATE_ATTRIBUTE',
    ],
    [
      'non-empty supported element',
      '<FlexQueryResponse><FlexStatement><Trade id="1"></Trade></FlexStatement></FlexQueryResponse>',
      'XML_NON_EMPTY_SUPPORTED_ELEMENT',
    ],
    ['invalid root', '<Other><Trade id="1" /></Other>', 'XML_INVALID_IBKR_ROOT'],
  ])('blocks hostile or malformed XML: %s', (_label, source, code) => {
    expect(() => parseIbkrFlexXml(source)).toThrow(code);
  });
});

function input(content: string, mediaType: string): AdapterInput {
  return { content, contentSha256: SYNTHETIC_HASH, mediaType };
}
