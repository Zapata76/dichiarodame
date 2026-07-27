/**
 * Purpose: Normalizes IBKR identifiers, dates, decimal strings, money, and quantities.
 * Boundaries:
 * - Performs no event classification, tax interpretation, I/O, or persistence.
 */
import {
  EventType,
  Instrument,
  RawRecord,
} from '../../domain/canonical-model';
import { currency, decimal, money, quantity } from '../../domain/value-objects';

export function amountFor(
  fields: Readonly<Record<string, string | null>>,
  eventType: EventType,
): ReturnType<typeof money> | null {
  const raw = field(fields, [
    'Amount',
    'amount',
    'Proceeds',
    'NetCash',
    'TradeMoney',
    'Value',
  ]);
  if (raw === '') {
    return eventType === 'position_snapshot' ? null : required('amount');
  }
  const code = field(fields, ['Currency', 'currency', 'CurrencyPrimary']).toUpperCase();
  return money(localeDecimal(raw), currency(code));
}

export function quantityFor(
  fields: Readonly<Record<string, string | null>>,
  eventType: EventType,
): ReturnType<typeof quantity> | null {
  const raw = field(fields, ['Quantity', 'quantity', 'Qty']);
  if (raw === '') {
    return ['trade', 'position_snapshot', 'transfer_in', 'transfer_out'].includes(
      eventType,
    )
      ? required('quantity')
      : null;
  }
  return quantity(localeDecimal(raw));
}

export function instrumentFrom(record: RawRecord): Instrument | null {
  if (!usesInstrument(record.recordType)) {
    return null;
  }
  const fields = record.originalFields;
  const isin =
    field(fields, ['ISIN']) ||
    (/^ISIN$/i.test(field(fields, ['SecurityIDType']))
      ? field(fields, ['SecurityID'])
      : '');
  const conid = field(fields, ['Conid', 'CONID']);
  const ticker = field(fields, ['Symbol', 'Ticker']);
  const selected = isin !== '' ? ['isin', isin] : conid !== ''
    ? ['conid', conid]
    : ticker !== ''
      ? ['ticker', ticker]
      : null;
  if (selected === null) {
    return null;
  }
  const code = field(fields, ['Currency', 'CurrencyPrimary']).toUpperCase();
  const safe = selected[1].replace(/[^A-Za-z0-9._:-]/g, '_').slice(0, 80);
  return {
    schemaVersion: '1.0.0',
    instrumentId: `instrument.ibkr.${selected[0]}.${safe}`,
    identifierType: selected[0] as 'isin' | 'conid' | 'ticker',
    identifierValue: selected[1],
    isin: isin || null,
    conid: conid || null,
    ticker: ticker || null,
    displayName: field(fields, ['Description', 'description']) || null,
    currency: code === '' ? null : currency(code),
    instrumentType: field(fields, ['AssetCategory', 'AssetClass']) || 'unknown',
    status: 'normalized',
  };
}

export function sourceDate(
  fields: Readonly<Record<string, string | null>>,
  keys: readonly string[],
): string | null {
  const value = field(fields, keys);
  if (value === '') {
    return null;
  }
  const match = value.match(/^(\d{4})[-/]?(\d{2})[-/]?(\d{2})/);
  if (match === null) {
    throw new Error('Invalid source date.');
  }
  return `${match[1]}-${match[2]}-${match[3]}`;
}

export function localeDecimal(value: string): string {
  let normalized = value.trim().replace(/[\s']/g, '');
  const parenthesized = normalized.startsWith('(') && normalized.endsWith(')');
  normalized = normalized.replace(/^\(|\)$/g, '');
  const comma = normalized.lastIndexOf(',');
  const dot = normalized.lastIndexOf('.');
  if (comma >= 0 && dot >= 0) {
    const decimalSeparator = comma > dot ? ',' : '.';
    const groupingSeparator = decimalSeparator === ',' ? '.' : ',';
    normalized = normalized.split(groupingSeparator).join('');
    normalized = normalized.replace(decimalSeparator, '.');
  } else if (comma >= 0) {
    normalized = normalized.replace(',', '.');
  }
  normalized = parenthesized ? `-${normalized}` : normalized;
  return decimal(normalized);
}

export function field(
  fields: Readonly<Record<string, string | null>>,
  keys: readonly string[],
): string {
  for (const key of keys) {
    const exact = fields[key];
    if (exact !== undefined && exact !== null) {
      return exact.trim();
    }
    const matching = Object.keys(fields).find(
      (candidate) => candidate.toLowerCase() === key.toLowerCase(),
    );
    if (matching !== undefined && fields[matching] !== null) {
      return fields[matching]?.trim() ?? '';
    }
  }
  return '';
}

function usesInstrument(type: string): boolean {
  return [
    'Trades',
    'CashTransactions',
    'OpenPositions',
    'Transfers',
    'CorporateActions',
    'SecuritiesInfo',
  ].includes(type);
}

function required(fieldName: string): never {
  throw new Error(`Missing ${fieldName}.`);
}
