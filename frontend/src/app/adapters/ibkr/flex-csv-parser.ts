/**
 * Purpose: Parses sectioned IBKR Flex CSV with BOM, delimiter, quoting, and row validation.
 * Boundaries:
 * - Preserves source strings and never converts financial values to binary numbers.
 */
import { IbkrParseResult, IbkrParsedRow } from './ibkr-types';

const maximumColumns = 256;
const maximumCellLength = 100_000;

export function parseIbkrFlexCsv(content: string): IbkrParseResult {
  const normalized = content.replace(/^\uFEFF/, '');
  const delimiter = detectDelimiter(normalized);
  const parsed = parseRows(normalized, delimiter);
  const headers = new Map<string, readonly string[]>();
  const rows: IbkrParsedRow[] = [];
  const warnings: string[] = [];
  for (const source of parsed) {
    if (source.cells.every((cell) => cell.trim() === '')) {
      continue;
    }
    const section = source.cells[0]?.trim() ?? '';
    const discriminator = source.cells[1]?.trim().toLowerCase() ?? '';
    if (section === '' || !['header', 'data'].includes(discriminator)) {
      warnings.push(`CSV_ROW_IGNORED:${source.line}`);
      continue;
    }
    if (discriminator === 'header') {
      const names = source.cells.slice(2).map((cell) => cell.trim());
      assertUniqueHeader(section, names, source.line);
      headers.set(section, names);
      continue;
    }
    const names = headers.get(section);
    if (names === undefined) {
      throw new Error(`CSV_DATA_BEFORE_HEADER:${source.line}`);
    }
    const values = source.cells.slice(2);
    if (values.length > names.length) {
      throw new Error(`CSV_TOO_MANY_FIELDS:${source.line}`);
    }
    const fields: Record<string, string | null> = {};
    names.forEach((name, index) => {
      fields[name] = values[index] === undefined || values[index] === ''
        ? null
        : values[index];
    });
    rows.push({
      section,
      locator: `csv:line:${source.line}`,
      fields,
    });
  }
  if (rows.length === 0) {
    throw new Error('CSV_NO_DATA_ROWS');
  }
  return {
    formatId: 'ibkr-flex-csv',
    formatVersion: 'flex-v1',
    rows,
    warnings,
  };
}

interface CsvSourceRow {
  readonly line: number;
  readonly cells: readonly string[];
}

function parseRows(content: string, delimiter: string): readonly CsvSourceRow[] {
  const rows: CsvSourceRow[] = [];
  let cells: string[] = [];
  let cell = '';
  let quoted = false;
  let quoteClosed = false;
  let line = 1;
  let rowLine = 1;
  for (let index = 0; index < content.length; index += 1) {
    const character = content[index];
    if (quoted) {
      if (character === '"' && content[index + 1] === '"') {
        cell += '"';
        index += 1;
      } else if (character === '"') {
        quoted = false;
        quoteClosed = true;
      } else {
        cell += character;
        if (cell.length > maximumCellLength) {
          throw new Error(`CSV_CELL_TOO_LARGE:${line}`);
        }
        if (character === '\n') {
          line += 1;
        }
      }
      continue;
    }
    if (quoteClosed && character !== delimiter && !/[\r\n]/.test(character)) {
      throw new Error(`CSV_CHARACTERS_AFTER_QUOTE:${line}`);
    }
    if (character === '"' && cell === '') {
      quoted = true;
    } else if (character === '"') {
      throw new Error(`CSV_UNEXPECTED_QUOTE:${line}`);
    } else if (character === delimiter) {
      cells.push(cell);
      cell = '';
      quoteClosed = false;
      assertRowLimits(cells);
    } else if (character === '\n' || character === '\r') {
      if (character === '\r' && content[index + 1] === '\n') {
        index += 1;
      }
      cells.push(cell);
      rows.push({ line: rowLine, cells });
      cells = [];
      cell = '';
      quoteClosed = false;
      line += 1;
      rowLine = line;
    } else {
      cell += character;
      if (cell.length > maximumCellLength) {
        throw new Error(`CSV_CELL_TOO_LARGE:${line}`);
      }
    }
  }
  if (quoted) {
    throw new Error(`CSV_UNCLOSED_QUOTE:${rowLine}`);
  }
  if (cell !== '' || cells.length > 0) {
    cells.push(cell);
    rows.push({ line: rowLine, cells });
  }
  return rows;
}

function detectDelimiter(content: string): ',' | ';' | '\t' {
  const line = content.split(/\r?\n/, 1)[0] ?? '';
  const candidates = [
    [',', countOutsideQuotes(line, ',')],
    [';', countOutsideQuotes(line, ';')],
    ['\t', countOutsideQuotes(line, '\t')],
  ] as const;
  const selected = [...candidates].sort((left, right) => right[1] - left[1])[0];
  if (selected === undefined || selected[1] < 2) {
    throw new Error('CSV_DELIMITER_NOT_DETECTED');
  }
  return selected[0];
}

function countOutsideQuotes(value: string, needle: string): number {
  let count = 0;
  let quoted = false;
  for (let index = 0; index < value.length; index += 1) {
    if (value[index] === '"') {
      quoted = value[index + 1] === '"' ? quoted : !quoted;
      if (value[index + 1] === '"') {
        index += 1;
      }
    } else if (!quoted && value[index] === needle) {
      count += 1;
    }
  }
  return count;
}

function assertUniqueHeader(
  section: string,
  names: readonly string[],
  line: number,
): void {
  if (
    names.length === 0 ||
    names.length > maximumColumns ||
    names.some((name) => name === '') ||
    new Set(names).size !== names.length
  ) {
    throw new Error(`CSV_INVALID_HEADER:${section}:${line}`);
  }
}

function assertRowLimits(cells: readonly string[]): void {
  if (cells.length > maximumColumns) {
    throw new Error('CSV_TOO_MANY_COLUMNS');
  }
}
