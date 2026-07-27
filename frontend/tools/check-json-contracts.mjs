/**
 * Purpose: Compiles shared JSON Schemas and validates synthetic cross-runtime fixtures.
 * Boundaries:
 * - Reads repository-owned schemas/fixtures only and performs no network or persistence.
 */
import { readFile } from 'node:fs/promises';
import { fileURLToPath } from 'node:url';
import path from 'node:path';
import Ajv2020 from 'ajv/dist/2020.js';

const frontendRoot = path.dirname(path.dirname(fileURLToPath(import.meta.url)));
const projectRoot = path.dirname(frontendRoot);
const schemaRoot = path.join(projectRoot, 'shared', 'schemas');
const fixtureRoot = path.join(projectRoot, 'shared', 'fixtures', 'synthetic');

const valueSchema = await readJson(path.join(schemaRoot, 'value-objects.schema.json'));
const domainSchema = await readJson(path.join(schemaRoot, 'canonical-domain.schema.json'));
const adapterSchema = await readJson(path.join(schemaRoot, 'source-adapter.schema.json'));
const caseSchema = await readJson(path.join(schemaRoot, 'ddmcase.schema.json'));
const stateSchema = await readJson(path.join(schemaRoot, 'ddmstate.schema.json'));
const reconciliationSchema = await readJson(
  path.join(schemaRoot, 'stateless-reconciliation.schema.json'),
);
const referenceDataSchema = await readJson(
  path.join(schemaRoot, 'reference-data.schema.json'),
);
const rtSchema = await readJson(
  path.join(schemaRoot, 'stateless-rt.schema.json'),
);
const rmSchema = await readJson(
  path.join(schemaRoot, 'stateless-rm.schema.json'),
);
const rwSchema = await readJson(
  path.join(schemaRoot, 'stateless-rw.schema.json'),
);
const domainFixture = await readJson(
  path.join(fixtureRoot, 'canonical-domain-roundtrip.json'),
);
const adapterFixture = await readJson(
  path.join(fixtureRoot, 'source-adapter-manifest.json'),
);
const ibkrAdapterFixture = await readJson(
  path.join(fixtureRoot, 'ibkr-source-adapter-manifest.json'),
);
const caseFixture = await readJson(
  path.join(fixtureRoot, 'portable-case-payload.json'),
);
const stateFixture = await readJson(
  path.join(fixtureRoot, 'portable-state-payload.json'),
);
const envelopes = await readJson(
  path.join(fixtureRoot, 'encrypted-portable-envelopes.json'),
);
const reconciliationFixture = await readJson(
  path.join(fixtureRoot, 'stateless-reconciliation-contract.json'),
);
const referenceDataFixture = await readJson(
  path.join(fixtureRoot, 'reference-rate-contract.json'),
);
const rtFixture = await readJson(
  path.join(fixtureRoot, 'stateless-rt-contract.json'),
);
const rmFixture = await readJson(
  path.join(fixtureRoot, 'stateless-rm-contract.json'),
);
const rwFixture = await readJson(
  path.join(fixtureRoot, 'stateless-rw-contract.json'),
);

const ajv = new Ajv2020({ allErrors: true, strict: true });
ajv.addSchema(valueSchema);
ajv.addSchema(domainSchema);
ajv.addSchema(adapterSchema);
ajv.addSchema(caseSchema);
ajv.addSchema(stateSchema);
ajv.addSchema(reconciliationSchema);
ajv.addSchema(referenceDataSchema);
ajv.addSchema(rtSchema);
ajv.addSchema(rmSchema);
ajv.addSchema(rwSchema);

const validateDomain = ajv.getSchema(domainSchema.$id);
const validateAdapter = ajv.getSchema(adapterSchema.$id);
assertValid(validateDomain, domainFixture, 'canonical domain');
assertValid(validateAdapter, adapterFixture, 'source adapter');
assertValid(validateAdapter, ibkrAdapterFixture, 'IBKR source adapter');
assertValid(ajv.getSchema(caseSchema.$id), envelopes.case, 'encrypted .ddmcase');
assertValid(ajv.getSchema(stateSchema.$id), envelopes.state, 'encrypted .ddmstate');
assertValid(
  ajv.getSchema(`${caseSchema.$id}#/$defs/Payload`),
  caseFixture,
  '.ddmcase payload',
);
assertValid(
  ajv.getSchema(`${stateSchema.$id}#/$defs/Payload`),
  stateFixture,
  '.ddmstate payload',
);
assertValid(
  ajv.getSchema(reconciliationSchema.$id),
  reconciliationFixture,
  'stateless reconciliation',
);
assertValid(
  ajv.getSchema(referenceDataSchema.$id),
  referenceDataFixture,
  'governed reference data',
);
assertValid(ajv.getSchema(rtSchema.$id), rtFixture, 'stateless Quadro RT');
assertValid(ajv.getSchema(rmSchema.$id), rmFixture, 'stateless Quadro RM');
assertValid(ajv.getSchema(rwSchema.$id), rwFixture, 'stateless Quadro RW');

const numericAmount = structuredClone(domainFixture);
numericAmount.canonicalEvents[0].amount.amount = 1234.5;
assertInvalid(validateDomain, numericAmount, 'numeric financial amount');

const numericQuantity = structuredClone(domainFixture);
numericQuantity.taxLots[0].quantity = 10;
assertInvalid(validateDomain, numericQuantity, 'numeric financial quantity');

const nonLocalAdapter = { ...adapterFixture, dataLocality: 'server-upload' };
assertInvalid(validateAdapter, nonLocalAdapter, 'non-browser adapter locality');

const numericTolerance = structuredClone(reconciliationFixture);
numericTolerance.request.tolerances.cash = 0.01;
assertInvalid(
  ajv.getSchema(reconciliationSchema.$id),
  numericTolerance,
  'numeric reconciliation tolerance',
);

const identityField = structuredClone(reconciliationFixture);
identityField.request.userId = 'forbidden';
assertInvalid(
  ajv.getSchema(reconciliationSchema.$id),
  identityField,
  'identity in stateless request',
);

const numericManualRate = structuredClone(referenceDataFixture);
numericManualRate.request.requests[0].manualAdjustment = {
  rate: 1.2,
  reason: 'Forbidden numeric rate',
};
assertInvalid(
  ajv.getSchema(referenceDataSchema.$id),
  numericManualRate,
  'numeric manual exchange rate',
);

const referenceIdentity = structuredClone(referenceDataFixture);
referenceIdentity.request.caseId = 'forbidden';
assertInvalid(
  ajv.getSchema(referenceDataSchema.$id),
  referenceIdentity,
  'identity in reference-rate request',
);

const numericRtAmount = structuredClone(rtFixture);
numericRtAmount.response.totals.amounts.taxableResult.analytic = 1;
assertInvalid(
  ajv.getSchema(rtSchema.$id),
  numericRtAmount,
  'numeric RT amount',
);

const rtIdentity = structuredClone(rtFixture);
rtIdentity.request.userId = 'forbidden';
assertInvalid(
  ajv.getSchema(rtSchema.$id),
  rtIdentity,
  'identity in stateless RT request',
);

const undocumentedLoss = structuredClone(rtFixture);
undocumentedLoss.request.priorLosses = [{
  lossId: 'loss.synthetic.undocumented',
  taxYear: '2023',
  sourceType: 'manual',
  amount: { amount: '10', currency: 'EUR' },
  sourceDocumentHash: 'd'.repeat(64),
  sourceLocator: 'synthetic:manual',
}];
assertInvalid(
  ajv.getSchema(rtSchema.$id),
  undocumentedLoss,
  'undocumented prior RT loss',
);

const numericRmAmount = structuredClone(rmFixture);
numericRmAmount.response.totals.amounts.grossIncome.analytic = 1;
assertInvalid(
  ajv.getSchema(rmSchema.$id),
  numericRmAmount,
  'numeric RM amount',
);

const rmIdentity = structuredClone(rmFixture);
rmIdentity.request.workspaceId = 'forbidden';
assertInvalid(
  ajv.getSchema(rmSchema.$id),
  rmIdentity,
  'identity in stateless RM request',
);

const undocumentedRmCategory = structuredClone(rmFixture);
undocumentedRmCategory.request.incomeClassifications = [{
  eventFingerprint: 'd'.repeat(64),
  category: 'inferred_other_income',
  stateCode: '069',
  rationale: 'Forbidden inferred classification',
  sourceDocumentHash: 'e'.repeat(64),
  sourceLocator: 'synthetic:forbidden',
}];
assertInvalid(
  ajv.getSchema(rmSchema.$id),
  undocumentedRmCategory,
  'undocumented RM category',
);

const numericRwValue = structuredClone(rwFixture);
numericRwValue.response.scenarios[0].summary.ivafe.analytic = 2.4;
assertInvalid(
  ajv.getSchema(rwSchema.$id),
  numericRwValue,
  'numeric RW amount',
);

const rwIdentity = structuredClone(rwFixture);
rwIdentity.request.accountId = 'forbidden';
assertInvalid(
  ajv.getSchema(rwSchema.$id),
  rwIdentity,
  'identity in stateless RW request',
);

const hiddenRwSelection = structuredClone(rwFixture);
hiddenRwSelection.request.scenarioSelection = {
  scenarioId: 'scenario.rw.inferred',
  confirmed: true,
  rationale: 'Forbidden inferred scenario',
  sourceDocumentHash: 'f'.repeat(64),
  sourceLocator: 'synthetic:forbidden',
};
assertInvalid(
  ajv.getSchema(rwSchema.$id),
  hiddenRwSelection,
  'inferred RW scenario',
);


const stateWithCaseOnlyData = {
  ...stateFixture,
  rawRecords: [],
};
assertInvalid(
  ajv.getSchema(`${stateSchema.$id}#/$defs/Payload`),
  stateWithCaseOnlyData,
  '.ddmstate containing raw records',
);

const weakKdf = structuredClone(envelopes.case);
weakKdf.encryption.kdf.iterations = 1000;
assertInvalid(
  ajv.getSchema(caseSchema.$id),
  weakKdf,
  '.ddmcase with weak KDF parameters',
);

for (const schema of [
  valueSchema,
  domainSchema,
  adapterSchema,
  caseSchema,
  stateSchema,
  reconciliationSchema,
  referenceDataSchema,
  rtSchema,
  rmSchema,
  rwSchema,
]) {
  if (JSON.stringify(schema).includes('"type":"number"')) {
    throw new Error(`Financial JSON number allowed by ${schema.$id}`);
  }
}

await import('./check-dossier-contract.mjs');

console.log(
  'Shared JSON contract validation: PASS (domain, portable, reconciliation, reference, RT, RM and RW schema 1.0.0)',
);

async function readJson(filePath) {
  return JSON.parse(await readFile(filePath, 'utf8'));
}

function assertValid(validate, value, label) {
  if (typeof validate !== 'function') {
    throw new Error(`Schema was not compiled: ${label}`);
  }
  if (!validate(value)) {
    throw new Error(`${label} fixture invalid: ${JSON.stringify(validate.errors)}`);
  }
}

function assertInvalid(validate, value, label) {
  if (typeof validate !== 'function' || validate(value)) {
    throw new Error(`Schema accepted forbidden case: ${label}`);
  }
}
