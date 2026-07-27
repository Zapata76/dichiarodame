/**
 * Purpose: Verifies that the reviewed malicious corpus is complete, synthetic, and bounded.
 * Boundaries:
 * - Reads authored fixtures only and never parses external files or constructs a real bomb.
 */
import { readFile } from 'node:fs/promises';

const corpus = new URL('../../shared/fixtures/malicious/', import.meta.url);
const textCases = {
  'xxe-doctype.xml': ['<!DOCTYPE', '<!ENTITY', 'synthetic'],
  'malformed-quotes.csv': ['"MAL-C-001"x'],
  'formula-injection.csv': ['"=2+2"', '"+SUM(A1:A2)"', '"@command"'],
};
const failures = [];

for (const [name, markers] of Object.entries(textCases)) {
  const source = await readFile(new URL(name, corpus), 'utf8');
  for (const marker of markers) {
    if (!source.includes(marker)) failures.push(`${name}: missing marker ${marker}`);
  }
}
for (const [name, minimum] of [
  ['archive-cases.json', 5],
  ['resource-limit-cases.json', 3],
]) {
  const document = JSON.parse(await readFile(new URL(name, corpus), 'utf8'));
  if (document.authoredSynthetic !== true || document.cases?.length < minimum) {
    failures.push(`${name}: invalid synthetic corpus contract.`);
  }
}

if (failures.length > 0) {
  process.stderr.write(`Malicious corpus check failed:\n- ${failures.join('\n- ')}\n`);
  process.exitCode = 1;
} else {
  process.stdout.write('Synthetic malicious-input corpus check: PASS (8 attack recipes)\n');
}
