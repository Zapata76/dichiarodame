/**
 * Purpose: Audits essential WCAG 2.2 AA semantics, keyboard focus, and palette contrast.
 * Boundaries:
 * - Provides deterministic static evidence and does not claim assistive-technology certification.
 */
import { readdir, readFile } from 'node:fs/promises';

const root = new URL('../', import.meta.url);
const index = await readFile(new URL('src/index.html', root), 'utf8');
const globalStyles = await readFile(new URL('src/styles.scss', root), 'utf8');
const shell = await readFile(new URL('src/app/app.html', root), 'utf8');
const templates = await collect(new URL('src/app/', root));
const failures = [];

if (!/<html\s+lang="it">/i.test(index)) failures.push('Document language is missing.');
if (!/class="skip-link"[^>]+href="#main-content"/i.test(shell)) {
  failures.push('Skip link to the main landmark is missing.');
}
if (!/<main\s+id="main-content"[^>]+tabindex="-1"/i.test(shell)) {
  failures.push('Focusable main landmark is missing.');
}
if (!/:focus-visible[\s\S]*outline:\s*3px/i.test(globalStyles)) {
  failures.push('Visible three-pixel keyboard focus style is missing.');
}

for (const template of templates) {
  const source = await readFile(template, 'utf8');
  const name = decodeURIComponent(template.pathname.split('/').pop() ?? '');
  if (name.endsWith('-page.component.html') && !/<h1\b/i.test(source)) {
    failures.push(`${name}: routed page has no h1.`);
  }
  if (/tabindex="[1-9]/i.test(source) || /\bautofocus\b/i.test(source)) {
    failures.push(`${name}: forced focus order or autofocus found.`);
  }
  inspectControls(name, source, failures);
  inspectLinks(name, source, failures);
}

const contrastPairs = [
  ['ink on canvas', '#172126', '#f6f3ec'],
  ['accent on canvas', '#3c6255', '#f6f3ec'],
  ['white on accent', '#ffffff', '#3c6255'],
  ['danger on warning surface', '#7a2e1d', '#fff4e8'],
  ['muted text on panel', '#665e52', '#f2eee5'],
  ['warning text on surface', '#723f00', '#fff8df'],
];
for (const [label, foreground, background] of contrastPairs) {
  const ratio = contrast(foreground, background);
  if (ratio < 4.5) failures.push(`${label}: contrast ${ratio.toFixed(2)} is below 4.5.`);
}

if (failures.length > 0) {
  process.stderr.write(`Accessibility audit failed:\n- ${failures.join('\n- ')}\n`);
  process.exitCode = 1;
} else {
  process.stdout.write(
    `Essential WCAG 2.2 AA static audit: PASS (${templates.length} templates, ${contrastPairs.length} contrast pairs)\n`,
  );
}

function inspectControls(name, source, findings) {
  const controls = /<(input|select|textarea|button)\b[\s\S]*?>/gi;
  for (const match of source.matchAll(controls)) {
    const tag = match[1].toLowerCase();
    const markup = match[0];
    const offset = match.index ?? 0;
    if (tag === 'button' && !/\btype="(?:button|submit|reset)"/i.test(markup)) {
      findings.push(`${name}: button without explicit type.`);
    }
    if (tag === 'button' || /\btype="hidden"/i.test(markup)) continue;
    const openLabel = source.lastIndexOf('<label', offset);
    const closedLabel = source.lastIndexOf('</label>', offset);
    const wrapped = openLabel > closedLabel;
    const id = markup.match(/\bid="([^"]+)"/i)?.[1];
    const referenced = id !== undefined && new RegExp(`for="${escape(id)}"`, 'i').test(source);
    const aria = /(?:\b|\[attr\.)(?:aria-label|aria-labelledby)\]?=/i.test(markup);
    if (!wrapped && !referenced && !aria) {
      findings.push(`${name}: ${tag} lacks an associated label.`);
    }
  }
}

function inspectLinks(name, source, findings) {
  for (const match of source.matchAll(/<a\b[\s\S]*?>/gi)) {
    if (
      /\btarget="_blank"/i.test(match[0]) &&
      !/\brel="[^"]*(?:noreferrer|noopener)[^"]*"/i.test(match[0])
    ) {
      findings.push(`${name}: target=_blank link lacks noreferrer/noopener.`);
    }
  }
}

function contrast(foreground, background) {
  const light = luminance(foreground);
  const dark = luminance(background);
  return (Math.max(light, dark) + 0.05) / (Math.min(light, dark) + 0.05);
}

function luminance(hex) {
  const channels = hex
    .replace('#', '')
    .match(/.{2}/g)
    .map((value) => Number.parseInt(value, 16) / 255)
    .map((value) => (value <= 0.04045 ? value / 12.92 : ((value + 0.055) / 1.055) ** 2.4));
  return 0.2126 * channels[0] + 0.7152 * channels[1] + 0.0722 * channels[2];
}

function escape(value) {
  return value.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
}

async function collect(directory) {
  const entries = await readdir(directory, { withFileTypes: true });
  const files = [];
  for (const entry of entries) {
    const target = new URL(`${entry.name}${entry.isDirectory() ? '/' : ''}`, directory);
    if (entry.isDirectory()) files.push(...(await collect(target)));
    else if (entry.name.endsWith('.html')) files.push(target);
  }
  return files;
}
