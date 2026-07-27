/**
 * Purpose: Generates the complete encrypted control dossier in browser memory.
 * Responsibilities:
 * - Coordinate case/state, XLSX, PDF, manifest, optional ZIP, hashes, and finalization.
 * Boundaries:
 * - Performs no HTTP, browser persistence, server export, or temporary-file work.
 */
import { Injectable, inject } from '@angular/core';
import { canonicalStringify } from '../../domain/serialization/canonical-serialization';
import { sha256Hex, utf8 } from '../portable/portable-bytes';
import { PortableWorkspaceService } from '../portable/portable-workspace.service';
import { SessionWorkspaceStore } from '../workspace/session-workspace.store';
import { SessionWorkspace } from '../workspace/workspace-model';
import { continuityState } from './continuity-state';
import {
  buildDossierManifest,
  spreadsheetRows,
  summaryLines,
} from './dossier-manifest';
import {
  DossierBundle,
  DossierExportOptions,
  DossierStatus,
  MemoryArtifact,
} from './export-model';
import { createSummaryPdf } from './pdf-writer';
import { WorkspaceReadinessService } from './workspace-readiness.service';
import { createXlsx } from './xlsx-writer';
import { createMemoryZip } from './zip-writer';

@Injectable({ providedIn: 'root' })
export class DossierExportService {
  private readonly store = inject(SessionWorkspaceStore);
  private readonly portable = inject(PortableWorkspaceService);
  private readonly readiness = inject(WorkspaceReadinessService);
  private releases: (() => void)[] = [];
  private buffers: Uint8Array[] = [];

  async generate(options: DossierExportOptions): Promise<DossierBundle> {
    const current = this.requireWorkspace();
    const readiness = this.readiness.evaluate(
      current,
      options.finalizationConfirmed,
    );
    if (
      options.finalizationConfirmed &&
      !readiness.eligibleForFinalization
    ) {
      throw new Error('FINALIZATION_BLOCKED');
    }
    const timestamp = exportTimestamp();
    const status = readiness.status;
    const snapshot = exportSnapshot(current, status, timestamp);
    const primary = await this.primaryArtifacts(
      snapshot,
      status,
      readiness,
      options.passphrase,
      timestamp,
    );
    const manifest = await this.manifestArtifact(
      snapshot,
      status,
      readiness,
      primary,
      timestamp,
    );
    const artifacts = options.includeZip
      ? [...primary, manifest, await dossierZip(snapshot, [...primary, manifest])]
      : [...primary, manifest];
    await verifyArtifactHashes(artifacts);
    this.commitSuccessfulExport(status);
    this.retain(artifacts);
    return { status, exportedAtLocal: timestamp, artifacts };
  }

  private async primaryArtifacts(
    workspace: SessionWorkspace,
    status: DossierStatus,
    readiness: ReturnType<WorkspaceReadinessService['evaluate']>,
    passphrase: string,
    timestamp: string,
  ): Promise<readonly MemoryArtifact[]> {
    const portableCase = await this.portable.createEncryptedCaseArtifact(
      workspace,
      passphrase,
      timestamp,
    );
    const caseArtifact = fromPortable(
      portableCase.bytes,
      fileName('DichiaroDaMe', workspace.taxYear, timestamp, 'ddmcase'),
      portableCase.contentSha256,
      'case',
    );
    const portableState = await this.portable.createEncryptedStateArtifact(
      continuityState(workspace, caseArtifact.contentSha256),
      passphrase,
      timestamp,
    );
    return [
      caseArtifact,
      fromPortable(
        portableState.bytes,
        `DichiaroDaMe_StatoFineAnno_${workspace.taxYear}.ddmstate`,
        portableState.contentSha256,
        'state',
      ),
      await xlsxArtifact(workspace, 'RT', status),
      await xlsxArtifact(workspace, 'RM', status),
      await xlsxArtifact(workspace, 'RW', status),
      await artifact(
        `Riepilogo_Dichiarazione_${workspace.taxYear}.pdf`,
        'application/pdf',
        createSummaryPdf(summaryLines(workspace, status, readiness, timestamp)),
        'summary',
      ),
    ];
  }

  private async manifestArtifact(
    workspace: SessionWorkspace,
    status: DossierStatus,
    readiness: ReturnType<WorkspaceReadinessService['evaluate']>,
    outputs: readonly MemoryArtifact[],
    timestamp: string,
  ): Promise<MemoryArtifact> {
    const manifest = buildDossierManifest(
      workspace,
      status,
      readiness,
      timestamp,
      outputs,
    );
    return artifact(
      `Manifest_${workspace.taxYear}.json`,
      'application/json',
      utf8(canonicalStringify(manifest)),
      'manifest',
    );
  }

  private commitSuccessfulExport(status: DossierStatus): void {
    if (status === 'FINALIZED') {
      const state = this.store.workspace()?.state;
      if (state === 'calculated') {
        this.store.transition('export_required', 'finalization_confirmed');
        this.store.transition('exported', 'dossier_generated');
      } else if (state === 'export_required') {
        this.store.transition('exported', 'dossier_generated');
      }
      this.store.update(
        (workspace) => workspace,
        'dossier_finalized',
        'Explicit user confirmation; no open blockers.',
      );
    }
    this.store.markExported();
  }

  private retain(artifacts: readonly MemoryArtifact[]): void {
    for (const release of this.releases) {
      release();
    }
    for (const buffer of this.buffers) {
      buffer.fill(0);
    }
    this.releases = [];
    this.buffers = [];
    for (const item of artifacts) {
      this.buffers.push(item.bytes);
      this.releases.push(this.store.registerBuffer(item.bytes));
    }
  }

  private requireWorkspace(): SessionWorkspace {
    const workspace = this.store.workspace();
    if (workspace === null) {
      throw new Error('WORKSPACE_EMPTY');
    }
    return workspace;
  }
}

export function downloadMemoryArtifact(item: MemoryArtifact): void {
  const blob = new Blob([item.bytes.slice().buffer], { type: item.mediaType });
  const url = URL.createObjectURL(blob);
  const anchor = document.createElement('a');
  anchor.href = url;
  anchor.download = item.filename;
  anchor.rel = 'noopener';
  anchor.click();
  URL.revokeObjectURL(url);
}

async function xlsxArtifact(
  workspace: SessionWorkspace,
  framework: 'RT' | 'RM' | 'RW',
  status: DossierStatus,
): Promise<MemoryArtifact> {
  return artifact(
    `Prospetto_${framework}_${workspace.taxYear}.xlsx`,
    'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    createXlsx(framework, spreadsheetRows(workspace, framework, status)),
    framework.toLowerCase() as 'rt' | 'rm' | 'rw',
  );
}

async function dossierZip(
  workspace: SessionWorkspace,
  artifacts: readonly MemoryArtifact[],
): Promise<MemoryArtifact> {
  return artifact(
    `Fascicolo_DichiaroDaMe_${workspace.taxYear}.zip`,
    'application/zip',
    createMemoryZip(
      artifacts.map((item) => ({ name: item.filename, bytes: item.bytes })),
    ),
    'dossier',
  );
}

async function artifact(
  filename: string,
  mediaType: string,
  bytes: Uint8Array,
  role: MemoryArtifact['role'],
): Promise<MemoryArtifact> {
  return {
    filename,
    mediaType,
    bytes,
    contentSha256: await sha256Hex(bytes),
    role,
  };
}

function fromPortable(
  bytes: Uint8Array,
  filename: string,
  contentSha256: string,
  role: 'case' | 'state',
): MemoryArtifact {
  return {
    filename,
    mediaType: 'application/octet-stream',
    bytes,
    contentSha256,
    role,
  };
}

function exportSnapshot(
  workspace: SessionWorkspace,
  status: DossierStatus,
  timestamp: string,
): SessionWorkspace {
  if (status !== 'FINALIZED') {
    return workspace;
  }
  return {
    ...workspace,
    state: 'exported',
    updatedAtLocal: timestamp,
    workspaceAudit: [
      ...workspace.workspaceAudit,
      {
        auditId: crypto.randomUUID(),
        actor: 'local-session',
        action: 'dossier_finalized',
        occurredAtLocal: timestamp,
        reason: 'Explicit user confirmation; no open blockers.',
      },
    ],
  };
}

function fileName(
  prefix: string,
  taxYear: string,
  timestamp: string,
  extension: string,
): string {
  const compact = timestamp
    .replaceAll('-', '')
    .replaceAll(':', '')
    .replace('T', '_')
    .replace('Z', '');
  return `${prefix}_${taxYear}_${compact}.${extension}`;
}

function exportTimestamp(): string {
  return new Date().toISOString().replace(/\.\d{3}Z$/, 'Z');
}

async function verifyArtifactHashes(
  artifacts: readonly MemoryArtifact[],
): Promise<void> {
  for (const item of artifacts) {
    if (await sha256Hex(item.bytes) !== item.contentSha256) {
      throw new Error('EXPORT_FAILED');
    }
  }
}
