/**
 * Purpose: Defines the internal, broker-format rows shared by IBKR detectors and parsers.
 * Boundaries:
 * - Contains source strings only and no tax, form, HTTP, or persistence types.
 */
export interface IbkrParsedRow {
  readonly section: string;
  readonly locator: string;
  readonly fields: Readonly<Record<string, string | null>>;
}

export interface IbkrParseResult {
  readonly formatId: 'ibkr-flex-csv' | 'ibkr-flex-xml';
  readonly formatVersion: 'flex-v1';
  readonly rows: readonly IbkrParsedRow[];
  readonly warnings: readonly string[];
}
