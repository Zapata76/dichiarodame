/**
 * Purpose: Neutralizes spreadsheet formula injection and escapes XML text.
 * Boundaries:
 * - Performs no numeric parsing, DOM work, or locale-dependent formatting.
 */
const formulaPrefixes = ['=', '+', '-', '@'] as const;

export function formulaSafeText(value: string): string {
  const trimmed = value.trimStart();
  return formulaPrefixes.some((prefix) => trimmed.startsWith(prefix))
    ? `'${value}`
    : value;
}

export function xmlText(value: string): string {
  return value
    .replaceAll('&', '&amp;')
    .replaceAll('<', '&lt;')
    .replaceAll('>', '&gt;')
    .replaceAll('"', '&quot;')
    .replaceAll("'", '&apos;');
}
