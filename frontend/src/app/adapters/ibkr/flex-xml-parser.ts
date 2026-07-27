/**
 * Purpose: Parses the supported attribute-only IBKR Flex XML subset after hostile-XML checks.
 * Boundaries:
 * - DTD/entities are forbidden and no general-purpose XML expansion is performed.
 */
import { IbkrParseResult, IbkrParsedRow } from './ibkr-types';

const supportedTags = new Map<string, string>([
  ['Trade', 'Trades'],
  ['CashTransaction', 'CashTransactions'],
  ['ForexTransaction', 'ForexTransactions'],
  ['OpenPosition', 'OpenPositions'],
  ['Transfer', 'Transfers'],
  ['CorporateAction', 'CorporateActions'],
  ['SecurityInfo', 'SecuritiesInfo'],
  ['AccountInformation', 'AccountInformation'],
]);

export function parseIbkrFlexXml(content: string): IbkrParseResult {
  assertIbkrXmlSafePrelude(content);
  if (!/<FlexQueryResponse\b/i.test(content) || !/<FlexStatement\b/i.test(content)) {
    throw new Error('XML_INVALID_IBKR_ROOT');
  }
  const rows: IbkrParsedRow[] = [];
  const elementPattern = /<([A-Za-z][\w:-]*)(\s[^<>]*?)?(\/?)>/g;
  let match: RegExpExecArray | null;
  while ((match = elementPattern.exec(content)) !== null) {
    const section = supportedTags.get(match[1]);
    if (section === undefined) {
      continue;
    }
    if (match[3] !== '/') {
      throw new Error(`XML_NON_EMPTY_SUPPORTED_ELEMENT:${match[1]}`);
    }
    rows.push({
      section,
      locator: `xml:${match[1]}:${rows.length + 1}`,
      fields: parseAttributes(match[2] ?? ''),
    });
  }
  if (rows.length === 0) {
    throw new Error('XML_NO_SUPPORTED_ROWS');
  }
  return {
    formatId: 'ibkr-flex-xml',
    formatVersion: 'flex-v1',
    rows,
    warnings: [],
  };
}

export function assertIbkrXmlSafePrelude(content: string): void {
  if (/<!DOCTYPE|<!ENTITY|SYSTEM\s+["']|PUBLIC\s+["']/i.test(content)) {
    throw new Error('XML_DTD_OR_ENTITY_FORBIDDEN');
  }
}

function parseAttributes(source: string): Readonly<Record<string, string | null>> {
  const fields: Record<string, string | null> = {};
  const attributePattern =
    /([A-Za-z_][\w:.-]*)\s*=\s*(?:"([^"]*)"|'([^']*)')/g;
  let match: RegExpExecArray | null;
  let consumed = '';
  while ((match = attributePattern.exec(source)) !== null) {
    if (Object.hasOwn(fields, match[1])) {
      throw new Error(`XML_DUPLICATE_ATTRIBUTE:${match[1]}`);
    }
    fields[match[1]] = decodeXml(match[2] ?? match[3] ?? '');
    consumed += match[0];
  }
  const compactSource = source.replace(/\s+/g, '');
  const compactConsumed = consumed.replace(/\s+/g, '');
  if (compactSource !== compactConsumed) {
    throw new Error('XML_MALFORMED_ATTRIBUTE');
  }
  return fields;
}

function decodeXml(value: string): string {
  return value.replace(
    /&(#x[0-9a-f]+|#\d+|amp|lt|gt|quot|apos);/gi,
    (entity, token: string) => {
      if (token.startsWith('#x')) {
        return safeCodePoint(Number.parseInt(token.slice(2), 16));
      }
      if (token.startsWith('#')) {
        return safeCodePoint(Number.parseInt(token.slice(1), 10));
      }
      const named: Record<string, string> = {
        amp: '&',
        lt: '<',
        gt: '>',
        quot: '"',
        apos: "'",
      };
      return named[token.toLowerCase()] ?? entity;
    },
  ).replace(/&[A-Za-z][\w.-]*;/g, () => {
    throw new Error('XML_UNKNOWN_ENTITY');
  });
}

function safeCodePoint(value: number): string {
  if (
    !Number.isInteger(value) ||
    value <= 0 ||
    value > 0x10ffff ||
    (value >= 0xd800 && value <= 0xdfff)
  ) {
    throw new Error('XML_INVALID_CODE_POINT');
  }
  return String.fromCodePoint(value);
}
