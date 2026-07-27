/**
 * Purpose: Prevents application cookie access from entering Angular source.
 * Boundaries:
 * - Does not inspect unrelated browser profile cookies.
 */
import { exitWithFindings, findPatterns } from './source-scan.mjs';

const findings = await findPatterns(new URL('../src', import.meta.url), [
  { name: 'document.cookie', pattern: /\bdocument\.cookie\b/ },
  { name: 'cookie assignment', pattern: /\bcookie\s*=/ },
]);

exitWithFindings('Cookie source scan', findings);
