/**
 * Purpose: Maps IBKR raw records into broker-neutral events and preferred instruments.
 * Responsibilities:
 * - Preserve provenance, decimal strings, source dates, and explicit unsupported outcomes.
 * Boundaries:
 * - Contains no realized-P&L, lot, tax, form, HTTP, or persistence logic.
 */
import {
  CanonicalEvent,
  EventType,
  Instrument,
  RawRecord,
  SourceDocumentRef,
} from '../../domain/canonical-model';
import { NormalizationResult } from '../../domain/ports/source-adapter';
import { eventFingerprint } from '../../domain/serialization/canonical-serialization';
import {
  amountFor,
  field,
  instrumentFrom,
  localeDecimal,
  quantityFor,
  sourceDate,
} from './ibkr-normalization-fields';

export async function normalizeIbkrRecords(
  records: readonly RawRecord[],
  document: SourceDocumentRef,
): Promise<NormalizationResult> {
  const events: CanonicalEvent[] = [];
  const instruments = new Map<string, Instrument>();
  const consumedRawRecordIds: string[] = [];
  const unsupportedRecords: RawRecord[] = [];
  for (const record of records) {
    const instrument = instrumentFrom(record);
    if (instrument !== null) {
      instruments.set(instrument.instrumentId, instrument);
    }
    if (isMetadata(record.recordType)) {
      consumedRawRecordIds.push(record.recordId);
      continue;
    }
    try {
      const event = await eventFrom(record, document, instrument);
      if (event === null) {
        unsupportedRecords.push(unsupported(record, unsupportedCode(record)));
      } else {
        events.push(event);
      }
    } catch {
      unsupportedRecords.push(unsupported(record, 'IBKR_REQUIRED_FIELD_INVALID'));
    }
  }
  return {
    events,
    instruments: [...instruments.values()],
    consumedRawRecordIds,
    unsupportedRecords,
  };
}

async function eventFrom(
  record: RawRecord,
  document: SourceDocumentRef,
  instrument: Instrument | null,
): Promise<CanonicalEvent | null> {
  const eventType = eventTypeFor(record);
  if (eventType === null) {
    return null;
  }
  const fields = record.originalFields;
  const eventBase = {
    schemaVersion: '1.0.0' as const,
    eventType,
    source: {
      documentHash: document.contentSha256,
      locator: record.sourceLocator,
      adapterId: document.adapterId,
      adapterVersion: document.adapterVersion,
      rawRecordId: record.recordId,
    },
    instrumentId: instrument?.instrumentId ?? null,
    tradeDate: eventType === 'trade' ? sourceDate(fields, ['TradeDate', 'dateTime']) : null,
    settlementDate:
      eventType === 'trade' ? sourceDate(fields, ['SettleDateTarget']) : null,
    paymentDate: isPayment(eventType)
      ? sourceDate(fields, ['Date', 'ReportDate', 'SettleDate'])
      : null,
    snapshotDate:
      eventType === 'position_snapshot'
        ? sourceDate(fields, ['ReportDate', 'Date'])
        : null,
    quantity: quantityFor(fields, eventType),
    amount: amountFor(fields, eventType),
    attributes: attributesFor(fields, eventType),
  };
  const fingerprint = await eventFingerprint(eventBase);
  return {
    ...eventBase,
    eventId: stableEventId(record),
    fingerprint,
    status: 'normalized',
    warnings: [],
  };
}

function eventTypeFor(record: RawRecord): EventType | null {
  switch (record.recordType) {
    case 'Trades':
      return 'trade';
    case 'ForexTransactions':
      return 'fx_conversion';
    case 'Transfers':
      return transferType(record.originalFields);
    case 'OpenPositions':
      return 'position_snapshot';
    case 'CorporateActions':
      return supportedCorporateAction(record.originalFields)
        ? 'corporate_action'
        : null;
    case 'CashTransactions':
      return cashType(record.originalFields);
    default:
      return null;
  }
}

function cashType(fields: Readonly<Record<string, string | null>>): EventType | null {
  const type = field(fields, ['Type', 'type']).toLowerCase();
  if (/dividend/.test(type)) {
    return 'dividend';
  }
  if (/withholding|tax/.test(type)) {
    return 'withholding_tax';
  }
  if (/interest/.test(type)) {
    return 'interest';
  }
  if (/fee|commission/.test(type)) {
    return 'fee';
  }
  if (/deposit|withdrawal|cash/.test(type)) {
    return 'cash_movement';
  }
  return null;
}

function transferType(
  fields: Readonly<Record<string, string | null>>,
): EventType {
  const direction = field(fields, ['Direction', 'direction', 'Type']).toLowerCase();
  return /out|withdraw|deliver/.test(direction) ? 'transfer_out' : 'transfer_in';
}

function attributesFor(
  fields: Readonly<Record<string, string | null>>,
  eventType: EventType,
): Readonly<Record<string, string | null>> {
  const attributes: Record<string, string | null> = {
    sourceType: field(fields, ['Type', 'TransactionType']) || null,
    side: eventType === 'trade'
      ? field(fields, ['BuySell', 'Buy/Sell']).toLowerCase() || null
      : null,
    brokerTransactionId:
      field(fields, ['TransactionID', 'TradeID', 'ID']) || null,
  };
  const commission = field(fields, ['IBCommission', 'Commission']);
  if (eventType === 'trade' && commission !== '') {
    attributes['commissionAmount'] = localeDecimal(commission);
    attributes['commissionCurrency'] =
      field(fields, ['IBCommissionCurrency', 'CommissionCurrency', 'Currency']) ||
      null;
  }
  return attributes;
}

function stableEventId(record: RawRecord): string {
  return record.recordId.replace(/^raw\./, 'event.');
}

function unsupported(record: RawRecord, code: string): RawRecord {
  return {
    ...record,
    status: 'unsupported',
    warnings: [...record.warnings, code],
  };
}

function unsupportedCode(record: RawRecord): string {
  return record.recordType === 'CorporateActions'
    ? 'IBKR_CORPORATE_ACTION_UNSUPPORTED'
    : 'IBKR_RECORD_TYPE_UNSUPPORTED';
}

function supportedCorporateAction(
  fields: Readonly<Record<string, string | null>>,
): boolean {
  return /split|stock dividend/i.test(field(fields, ['Type', 'ActionType']));
}

function isMetadata(type: string): boolean {
  return ['SecuritiesInfo', 'AccountInformation', 'BOF'].includes(type);
}

function isPayment(type: EventType): boolean {
  return ['dividend', 'interest', 'withholding_tax', 'fee', 'cash_movement'].includes(
    type,
  );
}
