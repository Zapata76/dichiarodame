/**
 * Purpose: Blocks obvious transmission of browser file objects by Angular source.
 * Boundaries:
 * - Complements, but does not replace, browser-level network assertions.
 */
import { exitWithFindings, findPatterns } from './source-scan.mjs';

const findings = await findPatterns(new URL('../src', import.meta.url), [
  { name: 'FormData construction', pattern: /\bnew\s+FormData\s*\(/ },
  { name: 'multipart content type', pattern: /multipart\/form-data/i },
  { name: 'direct filename payload', pattern: /\bfileName\s*:/ },
]);
findings.push(
  ...(await findPatterns(
    new URL('../src/app/core/portable', import.meta.url),
    [
      {
        name: 'portable HttpClient dependency',
        pattern: /@angular\/common\/http|\bHttpClient\b/,
      },
      { name: 'portable fetch call', pattern: /\bfetch\s*\(/ },
      { name: 'portable XMLHttpRequest', pattern: /\bXMLHttpRequest\b/ },
      { name: 'portable WebSocket', pattern: /\bWebSocket\b/ },
      { name: 'portable sendBeacon', pattern: /\bsendBeacon\s*\(/ },
    ],
    { exclude: /\.spec\.ts$/ },
  )),
  ...(await findPatterns(
    new URL('../src/app/core/intake', import.meta.url),
    [
      {
        name: 'intake HttpClient dependency',
        pattern: /@angular\/common\/http|\bHttpClient\b/,
      },
      { name: 'intake fetch call', pattern: /\bfetch\s*\(/ },
      { name: 'intake XMLHttpRequest', pattern: /\bXMLHttpRequest\b/ },
      { name: 'intake WebSocket', pattern: /\bWebSocket\b/ },
      { name: 'intake sendBeacon', pattern: /\bsendBeacon\s*\(/ },
      {
        name: 'filename in intake worker/core contract',
        pattern: /\b(?:selectedName|originalName|fileName|filename)\s*:/i,
      },
    ],
    { exclude: /\.spec\.ts$/ },
  )),
);

exitWithFindings('Original-file network boundary source scan', findings);
