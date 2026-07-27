/**
 * Purpose: Prevents browser persistence APIs from entering Angular source.
 * Boundaries:
 * - This is a static guard; runtime assertions are added with workspace features.
 */
import { exitWithFindings, findPatterns } from './source-scan.mjs';

const findings = await findPatterns(new URL('../src', import.meta.url), [
  { name: 'localStorage', pattern: /\blocalStorage\b/ },
  { name: 'sessionStorage', pattern: /\bsessionStorage\b/ },
  { name: 'IndexedDB', pattern: /\bindexedDB\b/ },
  { name: 'Cache API', pattern: /\bcaches\.(?:open|match|put)\b/ },
]);

exitWithFindings('Browser persistence source scan', findings);
