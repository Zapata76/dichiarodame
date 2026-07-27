/**
 * Purpose: Detects reviewed IBKR Flex CSV/XML structures without parsing financial values.
 * Boundaries:
 * - Uses in-memory text only and does not infer tax meaning.
 */
import {
  AdapterInput,
  DetectionResult,
} from '../../domain/ports/source-adapter';

export function detectIbkrFlex(input: AdapterInput): DetectionResult {
  const content = input.content.replace(/^\uFEFF/, '').trimStart();
  if (
    /^<\?xml[\s\S]*?<FlexQueryResponse\b/i.test(content) ||
    /^<FlexQueryResponse\b/i.test(content)
  ) {
    return detected('ibkr-flex-xml', 'IBKR_FLEX_XML_ROOT');
  }
  const firstRows = content.split(/\r?\n/, 8).join('\n');
  if (
    /(?:^|\n)\s*"?(?:BOF|Trades|CashTransactions|OpenPositions|SecuritiesInfo)"?\s*[,;\t]/i.test(
      firstRows,
    ) &&
    /[,;\t]"?(?:Header|Data)"?(?:[,;\t]|$)/i.test(firstRows)
  ) {
    return detected('ibkr-flex-csv', 'IBKR_FLEX_CSV_SECTION_ROWS');
  }
  return {
    detected: false,
    formatId: null,
    formatVersion: null,
    reasonCode: 'UNSUPPORTED_SOURCE_FORMAT',
  };
}

function detected(
  formatId: 'ibkr-flex-csv' | 'ibkr-flex-xml',
  reasonCode: string,
): DetectionResult {
  return {
    detected: true,
    formatId,
    formatVersion: 'flex-v1',
    reasonCode,
  };
}
