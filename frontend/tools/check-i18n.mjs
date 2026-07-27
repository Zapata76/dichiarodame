/**
 * Purpose: Verifies local translation catalogs have identical key coverage.
 * Boundaries:
 * - Reads bundled JSON only and never contacts translation services.
 */
import { readFile } from 'node:fs/promises';

function flattenKeys(value, prefix = '') {
  return Object.entries(value).flatMap(([key, nested]) => {
    const path = prefix === '' ? key : `${prefix}.${key}`;
    if (nested !== null && typeof nested === 'object' && !Array.isArray(nested)) {
      return flattenKeys(nested, path);
    }
    return [path];
  });
}

const index = await readFile(new URL('../src/index.html', import.meta.url), 'utf8');
const italian = JSON.parse(
  await readFile(new URL('../public/i18n/it.json', import.meta.url), 'utf8'),
);
const english = JSON.parse(
  await readFile(new URL('../public/i18n/en.json', import.meta.url), 'utf8'),
);
const italianKeys = flattenKeys(italian).sort();
const englishKeys = flattenKeys(english).sort();

if (!/<html\s+lang="it">/.test(index)) {
  process.stderr.write('The Angular document must declare lang="it".\n');
  process.exitCode = 1;
} else if (JSON.stringify(italianKeys) !== JSON.stringify(englishKeys)) {
  process.stderr.write('Italian and English translation keys differ.\n');
  process.exitCode = 1;
} else {
  process.stdout.write(`Translation catalog check: PASS (${italianKeys.length} keys)\n`);
}
