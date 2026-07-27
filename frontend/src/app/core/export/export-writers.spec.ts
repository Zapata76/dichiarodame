/**
 * Purpose: Verifies formula neutralization and valid memory-only ZIP/XLSX/PDF signatures.
 * Boundaries:
 * - Uses synthetic text and performs no filesystem, browser storage, or network work.
 */
import { formulaSafeText } from './formula-safety';
import { createSummaryPdf } from './pdf-writer';
import { createXlsx } from './xlsx-writer';
import { createMemoryZip } from './zip-writer';

describe('memory-only export writers', () => {
  it('neutralizes all spreadsheet formula prefixes including leading whitespace', () => {
    expect(formulaSafeText('=2+2')).toBe("'=2+2");
    expect(formulaSafeText(' +SUM(A1:A2)')).toBe("' +SUM(A1:A2)");
    expect(formulaSafeText('-1+2')).toBe("'-1+2");
    expect(formulaSafeText('@command')).toBe("'@command");
    expect(formulaSafeText('ordinary text')).toBe('ordinary text');
  });

  it('builds an OOXML ZIP with inline formula-safe cells and no formula element', () => {
    const workbook = createXlsx('RT', [
      ['path', 'value'],
      ['RT73', '=2+2'],
    ]);
    const decoded = new TextDecoder().decode(workbook);

    expect([...workbook.slice(0, 4)]).toEqual([0x50, 0x4b, 0x03, 0x04]);
    expect(decoded).toContain('[Content_Types].xml');
    expect(decoded).toContain('&apos;=2+2');
    expect(decoded).not.toContain('<f>');
  });

  it('creates a valid PDF header and ZIP central directory in memory', () => {
    const pdf = createSummaryPdf(['Synthetic summary', 'Status: DRAFT']);
    const archive = createMemoryZip([
      { name: 'summary.pdf', bytes: pdf },
      { name: 'manifest.json', bytes: new TextEncoder().encode('{}') },
    ]);
    const pdfText = new TextDecoder().decode(pdf);
    const zipText = new TextDecoder().decode(archive);

    expect(pdfText.startsWith('%PDF-1.4')).toBe(true);
    expect(pdfText.endsWith('%%EOF\n')).toBe(true);
    expect(zipText).toContain('summary.pdf');
    expect(zipText).toContain('manifest.json');
    expect([...archive.slice(-22, -18)]).toEqual([0x50, 0x4b, 0x05, 0x06]);
  });
});
