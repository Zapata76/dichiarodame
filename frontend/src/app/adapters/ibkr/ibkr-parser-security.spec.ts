/**
 * Purpose: Property-tests IBKR parsers for deterministic bounded handling of mutated input.
 * Boundaries:
 * - Uses seeded synthetic strings only and never reads files, opens archives, or uses network.
 */
import { parseIbkrFlexCsv } from './flex-csv-parser';
import { parseIbkrFlexXml } from './flex-xml-parser';

describe('IBKR parser security properties', () => {
  it('round-trips seeded quoted CSV fields deterministically', () => {
    const random = seeded(0x51ce11);
    const alphabet = 'abc XYZ,;\\t"<>+-=@0123456789';
    for (let index = 0; index < 160; index += 1) {
      const value = generatedValue(random, alphabet, 8 + (index % 40));
      const source = [
        '"Trades","Header","TransactionID","Description"',
        `"Trades","Data","PROP-${index}","${value.replaceAll('"', '""')}"`,
      ].join('\n');

      expect(parseIbkrFlexCsv(source)).toEqual(parseIbkrFlexCsv(source));
      expect(parseIbkrFlexCsv(source).rows[0]?.fields['Description']).toBe(value);
    }
  });

  it('is deterministic and terminating for seeded CSV mutations', () => {
    const random = seeded(0xc5f00d);
    const base = [
      '"Trades","Header","TransactionID","TradeDate","Quantity","Proceeds","Currency"',
      '"Trades","Data","PROP-1","2025-01-10","1","-1.00","EUR"',
    ].join('\n');
    const started = performance.now();

    for (let index = 0; index < 320; index += 1) {
      const mutated = mutate(base, random, index % 6);
      expect(csvOutcome(mutated)).toEqual(csvOutcome(mutated));
    }
    expect(performance.now() - started).toBeLessThan(2_500);
  });

  it('is deterministic and terminating for seeded XML mutations', () => {
    const random = seeded(0x7ee123);
    const base =
      '<FlexQueryResponse><FlexStatement><Trade transactionID="PROP-1" />' +
      '</FlexStatement></FlexQueryResponse>';
    const started = performance.now();

    for (let index = 0; index < 200; index += 1) {
      const mutated = mutate(base, random, index % 5);
      expect(xmlOutcome(mutated)).toEqual(xmlOutcome(mutated));
    }
    expect(performance.now() - started).toBeLessThan(2_500);
  });

  it('enforces column and cell hard limits at their first invalid value', () => {
    const columns = Array.from({ length: 257 }, (_value, index) => `"F${index}"`);
    const header = ['"Trades"', '"Header"', ...columns].join(',');
    const data = ['"Trades"', '"Data"', ...columns.map(() => '"x"')].join(',');
    expect(() => parseIbkrFlexCsv(`${header}\n${data}`)).toThrow(
      'CSV_TOO_MANY_COLUMNS',
    );

    const oversized = 'A'.repeat(100_001);
    expect(() =>
      parseIbkrFlexCsv(
        '"Trades","Header","ID","Description"\n' +
          `"Trades","Data","PROP-LIMIT","${oversized}"`,
      ),
    ).toThrow('CSV_CELL_TOO_LARGE');
  });
});

function csvOutcome(source: string): string {
  try {
    const result = parseIbkrFlexCsv(source);
    return JSON.stringify({
      rows: result.rows.length,
      warnings: result.warnings,
      first: result.rows[0]?.locator ?? null,
    });
  } catch (error) {
    return stableError(error);
  }
}

function xmlOutcome(source: string): string {
  try {
    const result = parseIbkrFlexXml(source);
    return JSON.stringify({
      rows: result.rows.length,
      warnings: result.warnings,
      first: result.rows[0]?.locator ?? null,
    });
  } catch (error) {
    return stableError(error);
  }
}

function stableError(error: unknown): string {
  const message = error instanceof Error ? error.message : String(error);
  expect(message).toMatch(/^[A-Z][A-Z0-9_]*(?::[A-Za-z0-9_.:-]+)*$/);
  return `ERROR:${message}`;
}

function mutate(value: string, random: () => number, kind: number): string {
  const position = Math.floor(random() * Math.max(1, value.length));
  const replacement = ['"', ',', '\n', '<', '>', '\u0000'][kind] ?? 'X';
  if (kind % 3 === 0) return value.slice(0, position) + replacement + value.slice(position);
  if (kind % 3 === 1) return value.slice(0, position) + value.slice(position + 1);
  return value.slice(0, position) + replacement + value.slice(position + 1);
}

function generatedValue(
  random: () => number,
  alphabet: string,
  length: number,
): string {
  return Array.from(
    { length },
    () => alphabet[Math.floor(random() * alphabet.length)] ?? 'x',
  ).join('');
}

function seeded(initial: number): () => number {
  let state = initial >>> 0;
  return () => {
    state = (Math.imul(state, 1_664_525) + 1_013_904_223) >>> 0;
    return state / 4_294_967_296;
  };
}
