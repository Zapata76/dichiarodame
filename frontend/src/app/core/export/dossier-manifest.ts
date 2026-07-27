/**
 * Purpose: Builds a portable control manifest from volatile evidence and output hashes.
 * Boundaries:
 * - Contains no passphrase, original file bytes, filesystem path, or tax inference.
 */
import { SessionWorkspace } from '../workspace/workspace-model';
import {
  DOSSIER_APP_VERSION,
  DOSSIER_BUILD_REVISION,
  GOVERNED_RULE_RELEASES,
} from './dossier-governance';
import {
  DossierManifest,
  DossierReadiness,
  DossierStatus,
  ManifestOutput,
  MemoryArtifact,
} from './export-model';

const disclaimer =
  'Output di supporto: non equivale a validazione professionale, invio della dichiarazione o pagamento F24.';

export function buildDossierManifest(
  workspace: SessionWorkspace,
  status: DossierStatus,
  readiness: DossierReadiness,
  exportedAtLocal: string,
  outputs: readonly MemoryArtifact[],
): DossierManifest {
  return {
    schemaVersion: '1.0.0',
    status,
    app: {
      version: DOSSIER_APP_VERSION,
      buildRevision: DOSSIER_BUILD_REVISION,
      edition: 'community-local',
    },
    caseSchemaVersion: '1.0.0',
    taxYear: workspace.taxYear,
    formYear: workspace.formYear,
    exportedAtLocal,
    adapters: adapters(workspace),
    documents: workspace.sourceDocumentRefs.map((document) => ({
      documentId: document.documentId,
      role: document.role,
      sha256: document.contentSha256,
    })),
    documentChecklist: documentChecklist(workspace),
    ruleReleases: GOVERNED_RULE_RELEASES,
    exchangeRateSources: exchangeRateSources(workspace),
    adjustments: workspace.adjustments.map((adjustment) => ({
      adjustmentId: adjustment.adjustmentId,
      reason: adjustment.reason,
      createdAtLocal: adjustment.createdAtLocal,
    })),
    scenarios: workspace.calculationScenarios.map((scenario) => ({
      scenarioId: scenario.scenarioId,
      kind: scenario.kind,
      selected: scenario.selected,
    })),
    reconciliationState: workspace.state,
    blockers: readiness.blockers,
    reviews: readiness.reviews,
    warnings: readiness.warnings,
    outputs: outputs.map(outputRecord),
    disclaimer,
  };
}

export function summaryLines(
  workspace: SessionWorkspace,
  status: DossierStatus,
  readiness: DossierReadiness,
  exportedAtLocal: string,
): readonly string[] {
  return [
    'DICHIARO DA ME - RIEPILOGO DICHIARAZIONE',
    `Stato output: ${status}`,
    `Periodo imposta: ${workspace.taxYear}`,
    `Modello: Redditi PF ${workspace.formYear}`,
    `Esportato: ${exportedAtLocal}`,
    `Documenti referenziati: ${workspace.sourceDocumentRefs.length}`,
    `Record canonici: ${workspace.canonicalEvents.length}`,
    `Rettifiche manuali: ${workspace.adjustments.length}`,
    `Determinazioni fiscali: ${workspace.taxDeterminations.length}`,
    `Mapping RT: ${mappingCount(workspace, 'RT')}`,
    `Mapping RM: ${mappingCount(workspace, 'RM')}`,
    `Mapping RW: ${mappingCount(workspace, 'RW')}`,
    `Blocker: ${readiness.blockers.length}`,
    `Revisioni aperte: ${readiness.reviews.length}`,
    `Avvisi: ${readiness.warnings.length}`,
    '',
    disclaimer,
    'Dichiaro da me non conserva copie. Conservare il fascicolo e i documenti originali.',
  ];
}

export function spreadsheetRows(
  workspace: SessionWorkspace,
  framework: 'RT' | 'RM' | 'RW',
  status: DossierStatus,
): readonly (readonly string[])[] {
  const fields = workspace.formMappings.filter(
    (record) =>
      record['framework'] === framework &&
      record['kind'] === 'form_mapping_field',
  );
  return [
    ['OUTPUT_STATUS', status, '', '', '', '', ''],
    ['path', 'analytic', 'rounded', 'scale', 'method', 'source', 'mappingVersion'],
    ...fields.map((record) => [
      value(record['path']),
      value(record['analytic']),
      value(record['rounded']),
      value(record['scale']),
      value(record['method']),
      value(record['source'] ?? record['sourceTotal']),
      value(record['mappingVersion']),
    ]),
  ];
}

function outputRecord(artifact: MemoryArtifact): ManifestOutput {
  return {
    filename: artifact.filename,
    mediaType: artifact.mediaType,
    role: artifact.role,
    sha256: artifact.contentSha256,
    byteLength: String(artifact.bytes.length),
  };
}

function adapters(workspace: SessionWorkspace): DossierManifest['adapters'] {
  const seen = new Set<string>();
  return workspace.sourceDocumentRefs
    .filter((document) => {
      const key = `${document.adapterId}|${document.adapterVersion}`;
      if (seen.has(key)) {
        return false;
      }
      seen.add(key);
      return true;
    })
    .map((document) => ({
      id: document.adapterId,
      version: document.adapterVersion,
    }));
}

function documentChecklist(
  workspace: SessionWorkspace,
): DossierManifest['documentChecklist'] {
  const roles = new Set(workspace.sourceDocumentRefs.map((item) => item.role));
  const types = new Set(workspace.rawRecords.map((item) => item.recordType));
  return [
    { checklistId: 'activity', required: true, present: roles.has('activity') },
    {
      checklistId: 'positions',
      required: true,
      present: roles.has('positions') || types.has('OpenPositions'),
    },
    {
      checklistId: 'security',
      required: false,
      present: types.has('SecuritiesInfo'),
    },
    {
      checklistId: 'cash',
      required: false,
      present: roles.has('cash') || types.has('CashTransactions'),
    },
  ];
}

function exchangeRateSources(
  workspace: SessionWorkspace,
): DossierManifest['exchangeRateSources'] {
  const seen = new Set<string>();
  return workspace.exchangeRates
    .filter((record) => {
      const key = `${value(record['sourceId'])}|${value(record['datasetSha256'])}`;
      if (key === '|' || seen.has(key)) {
        return false;
      }
      seen.add(key);
      return true;
    })
    .map((record) => ({
      sourceId: value(record['sourceId']),
      datasetSha256: value(record['datasetSha256']),
      ruleSetVersion: value(record['ruleSetVersion']),
    }));
}

function mappingCount(
  workspace: SessionWorkspace,
  framework: string,
): number {
  return workspace.formMappings.filter(
    (record) =>
      record['framework'] === framework &&
      record['kind'] === 'form_mapping_field',
  ).length;
}

function value(input: string | boolean | null | undefined): string {
  return input === null || input === undefined ? '' : String(input);
}
