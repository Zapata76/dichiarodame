/**
 * Purpose: Verifies the built application shell and absence of PWA artifacts.
 * Boundaries:
 * - Checks the production output without starting a public listener.
 */
import { access, readdir, readFile } from 'node:fs/promises';

const browserDirectory = new URL('../dist/frontend/browser/', import.meta.url);
await access(browserDirectory);
const names = await readdir(browserDirectory);
const forbidden = names.filter((name) => /(?:service-worker|ngsw|manifest\.webmanifest)/i.test(name));
const index = await readFile(new URL('index.html', browserDirectory), 'utf8');

if (forbidden.length > 0 || !index.includes('<ddm-root')) {
  process.stderr.write(`Built shell verification failed: ${forbidden.join(', ')}\n`);
  process.exitCode = 1;
} else {
  process.stdout.write('Built shell and no-PWA verification: PASS\n');
}
