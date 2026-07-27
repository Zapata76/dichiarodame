/**
 * Purpose: Produces a compact printable PDF summary entirely in browser memory.
 * Boundaries:
 * - Uses a built-in PDF font and performs no HTML rendering, network, or disk I/O.
 */
export function createSummaryPdf(lines: readonly string[]): Uint8Array {
  const content = pdfContent(lines.flatMap(wrapLine).slice(0, 48));
  const objects = [
    '<< /Type /Catalog /Pages 2 0 R >>',
    '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
    '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 4 0 R >> >> /Contents 5 0 R >>',
    '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>',
    `<< /Length ${byteLength(content)} >>\nstream\n${content}\nendstream`,
  ];
  const header = '%PDF-1.4\n%\xE2\xE3\xCF\xD3\n';
  const offsets: number[] = [0];
  let body = header;
  for (let index = 0; index < objects.length; index += 1) {
    offsets.push(byteLength(body));
    body += `${index + 1} 0 obj\n${objects[index]}\nendobj\n`;
  }
  const crossReference = byteLength(body);
  body += `xref\n0 ${objects.length + 1}\n`;
  body += '0000000000 65535 f \n';
  body += offsets
    .slice(1)
    .map((offset) => `${String(offset).padStart(10, '0')} 00000 n \n`)
    .join('');
  body += `trailer\n<< /Size ${objects.length + 1} /Root 1 0 R >>\n`;
  body += `startxref\n${crossReference}\n%%EOF\n`;
  return new TextEncoder().encode(body);
}

function pdfContent(lines: readonly string[]): string {
  const commands = ['BT', '/F1 10 Tf', '48 794 Td', '13 TL'];
  for (const [index, line] of lines.entries()) {
    if (index > 0) {
      commands.push('T*');
    }
    commands.push(`(${escapePdf(ascii(line))}) Tj`);
  }
  commands.push('ET');
  return commands.join('\n');
}

function wrapLine(value: string): readonly string[] {
  const words = value.trim().split(/\s+/);
  const lines: string[] = [];
  let current = '';
  for (const word of words) {
    const candidate = current === '' ? word : `${current} ${word}`;
    if (candidate.length <= 88) {
      current = candidate;
    } else {
      lines.push(current);
      current = word;
    }
  }
  if (current !== '' || lines.length === 0) {
    lines.push(current);
  }
  return lines;
}

function ascii(value: string): string {
  return value
    .normalize('NFD')
    .replace(/[\u0300-\u036f]/g, '')
    .replace(/[^\x20-\x7e]/g, '?');
}

function escapePdf(value: string): string {
  return value
    .replaceAll('\\', '\\\\')
    .replaceAll('(', '\\(')
    .replaceAll(')', '\\)');
}

function byteLength(value: string): number {
  return new TextEncoder().encode(value).length;
}
