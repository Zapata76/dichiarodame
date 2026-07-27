/**
 * Purpose: Provides deterministic static source scanning for frontend privacy checks.
 * Boundaries:
 * - Reads only repository source files and never user-selected documents.
 */
import { readdir, readFile } from 'node:fs/promises';
import { extname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const supportedExtensions = new Set(['.html', '.js', '.mjs', '.scss', '.ts']);

export async function collectSourceFiles(directory) {
  const localDirectory =
    directory instanceof URL ? fileURLToPath(directory) : directory;
  const entries = await readdir(localDirectory, { withFileTypes: true });
  const files = [];
  for (const entry of entries) {
    const path = join(localDirectory, entry.name);
    if (entry.isDirectory()) {
      files.push(...(await collectSourceFiles(path)));
    } else if (supportedExtensions.has(extname(entry.name))) {
      files.push(path);
    }
  }
  return files.sort();
}

export async function findPatterns(directory, rules, options = {}) {
  const findings = [];
  for (const path of await collectSourceFiles(directory)) {
    if (options.exclude?.test(path)) {
      continue;
    }
    const source = await readFile(path, 'utf8');
    for (const rule of rules) {
      if (rule.pattern.test(source)) {
        findings.push(`${rule.name}: ${path}`);
      }
    }
  }
  return findings;
}

export function exitWithFindings(label, findings) {
  if (findings.length > 0) {
    process.stderr.write(`${label}\n${findings.join('\n')}\n`);
    process.exitCode = 1;
    return;
  }
  process.stdout.write(`${label}: PASS\n`);
}
