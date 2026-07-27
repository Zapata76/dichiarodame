/**
 * Purpose: Verifies restrictive local CSP and absence of dangerous runtime escape hatches.
 * Boundaries:
 * - Reads repository source only and performs no network, build, or source mutation.
 */
import { readdir, readFile } from 'node:fs/promises';

const root = new URL('../', import.meta.url);
const index = await readFile(new URL('src/index.html', root), 'utf8');
const proxy = JSON.parse(await readFile(new URL('proxy.conf.json', root), 'utf8'));
const sourceFiles = await collect(new URL('src/app/', root));
const source = (
  await Promise.all(sourceFiles.map((file) => readFile(file, 'utf8')))
).join('\n');
const requiredDirectives = [
  "default-src 'self'",
  "script-src 'self'",
  "connect-src 'self' http://127.0.0.1:8188 http://localhost:8188",
  "worker-src 'self' blob:",
  "font-src 'none'",
  "object-src 'none'",
  "base-uri 'self'",
  "form-action 'self'",
];
const failures = requiredDirectives
  .filter((directive) => !index.includes(directive))
  .map((directive) => `Missing CSP directive: ${directive}`);

if (/<(?:script|link|img)\b[^>]+(?:src|href)=["']https?:/i.test(index)) {
  failures.push('Remote runtime asset found in index.html.');
}
for (const [label, pattern] of Object.entries({
  'HTML injection binding': /\[innerHTML\]|bypassSecurityTrust/i,
  'dynamic code execution': /\beval\s*\(|new\s+Function\s*\(/,
  'remote runtime asset': /<(?:script|link|img)\b[^>]+(?:src|href)=["']https?:/i,
  'web analytics': /\b(?:gtag\s*\(|google-analytics\.com|segment\.com|mixpanel|hotjar)\b/i,
})) {
  if (pattern.test(source)) {
    failures.push(`${label} found in Angular source.`);
  }
}
if (
  proxy['/api']?.target !== 'http://127.0.0.1:8188' ||
  proxy['/api']?.changeOrigin !== false
) {
  failures.push('Development API proxy is not strict loopback/changeOrigin=false.');
}

if (failures.length > 0) {
  process.stderr.write(`Runtime security check failed:\n- ${failures.join('\n- ')}\n`);
  process.exitCode = 1;
} else {
  process.stdout.write('Runtime CSP and injection boundary check: PASS\n');
}

async function collect(directory) {
  const entries = await readdir(directory, { withFileTypes: true });
  const files = [];
  for (const entry of entries) {
    const target = new URL(`${entry.name}${entry.isDirectory() ? '/' : ''}`, directory);
    if (entry.isDirectory()) {
      files.push(...(await collect(target)));
    } else if (/\.(?:html|ts)$/.test(entry.name)) {
      files.push(target);
    }
  }
  return files;
}
