/**
 * Purpose: Compiles the dossier manifest contract and exercises finalization/privacy negatives.
 * Boundaries:
 * - Reads repository-owned schema and fixture only; performs no network or writes.
 */
import { readFile } from 'node:fs/promises';
import { fileURLToPath } from 'node:url';
import path from 'node:path';
import Ajv2020 from 'ajv/dist/2020.js';

const frontendRoot = path.dirname(
  path.dirname(fileURLToPath(import.meta.url)),
);
const projectRoot = path.dirname(frontendRoot);
const schema = await readJson(
  path.join(projectRoot, 'shared', 'schemas', 'dossier-manifest.schema.json'),
);
const fixture = await readJson(
  path.join(
    projectRoot,
    'shared',
    'fixtures',
    'synthetic',
    'dossier-manifest.json',
  ),
);
const ajv = new Ajv2020({ allErrors: true, strict: true });
const validate = ajv.compile(schema);

if (!validate(fixture)) {
  throw new Error(`Dossier fixture invalid: ${JSON.stringify(validate.errors)}`);
}

const identity = structuredClone(fixture);
identity.userId = 'forbidden';
if (validate(identity)) {
  throw new Error('Dossier contract accepted an identity field.');
}

const dishonestFinalization = structuredClone(fixture);
dishonestFinalization.status = 'FINALIZED';
if (validate(dishonestFinalization)) {
  throw new Error('Dossier contract accepted FINALIZED with an open review.');
}

if (JSON.stringify(schema).includes('"type":"number"')) {
  throw new Error('Dossier contract permits JSON numeric values.');
}

console.log('Dossier manifest contract validation: PASS');

async function readJson(filePath) {
  return JSON.parse(await readFile(filePath, 'utf8'));
}
