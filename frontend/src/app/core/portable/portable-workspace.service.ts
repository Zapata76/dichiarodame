/**
 * Purpose: Coordinates client-only case/state exports, verification, and atomic case imports.
 * Boundaries:
 * - Performs no HTTP, persistence, original-file mutation, or passphrase retention.
 */
import { Injectable, inject } from '@angular/core';
import { canonicalStringify } from '../../domain/serialization/canonical-serialization';
import { SessionWorkspaceStore } from '../workspace/session-workspace.store';
import { SessionWorkspace } from '../workspace/workspace-model';
import { decodeUtf8, sha256Hex, utf8 } from './portable-bytes';
import { PortableCodecService } from './portable-codec.service';
import { PortableCryptoService } from './portable-crypto.service';
import { PortableFileError } from './portable-file-error';
import {
  ClearPortableCase,
  PORTABLE_FORMAT_VERSION,
  PortableArtifact,
  PortableStatePayload,
} from './portable-types';

export interface VerifiedCaseSummary {
  readonly caseId: string;
  readonly taxYear: string;
  readonly formYear: string;
  readonly state: string;
}

@Injectable({ providedIn: 'root' })
export class PortableWorkspaceService {
  private readonly codec = inject(PortableCodecService);
  private readonly crypto = inject(PortableCryptoService);
  private readonly store = inject(SessionWorkspaceStore);

  async exportEncryptedCase(
    passphrase: string,
  ): Promise<PortableArtifact> {
    const workspace = this.requireWorkspace();
    const timestamp = portableTimestamp();
    const artifact = await this.createEncryptedCaseArtifact(
      workspace,
      passphrase,
      timestamp,
    );
    this.store.markExported();
    return artifact;
  }

  async createEncryptedCaseArtifact(
    workspace: SessionWorkspace,
    passphrase: string,
    timestamp: string,
  ): Promise<PortableArtifact> {
    const plaintext = await this.codec.serializeCase(workspace, timestamp);
    const envelope = await this.crypto.encrypt('case', plaintext, passphrase);
    return artifactFor(
      canonicalStringify(envelope),
      caseName(workspace.taxYear, timestamp, 'ddmcase'),
      true,
      'case',
    );
  }

  async exportClearCase(confirmed: boolean): Promise<PortableArtifact> {
    if (!confirmed) {
      throw new PortableFileError('INVALID_FILE');
    }
    const workspace = this.requireWorkspace();
    const timestamp = portableTimestamp();
    const payload = JSON.parse(
      await this.codec.serializeCase(workspace, timestamp),
    ) as ClearPortableCase['payload'];
    const clear: ClearPortableCase = {
      magic: 'DICHIARO_DA_ME_CASE_CLEAR',
      formatVersion: '1.0.0',
      warning: 'UNENCRYPTED_LOCAL_EXPORT',
      payload,
    };
    const artifact = await artifactFor(
      canonicalStringify(clear),
      caseName(workspace.taxYear, timestamp, 'json'),
      false,
      'case',
    );
    this.store.markExported();
    return artifact;
  }

  async exportEncryptedState(
    input: Omit<PortableStatePayload, 'header' | 'integrity'>,
    passphrase: string,
  ): Promise<PortableArtifact> {
    return this.createEncryptedStateArtifact(
      input,
      passphrase,
      portableTimestamp(),
    );
  }

  async createEncryptedStateArtifact(
    input: Omit<PortableStatePayload, 'header' | 'integrity'>,
    passphrase: string,
    timestamp: string,
  ): Promise<PortableArtifact> {
    const plaintext = await this.codec.serializeState(input);
    const envelope = await this.crypto.encrypt('state', plaintext, passphrase);
    return artifactFor(
      canonicalStringify(envelope),
      caseName(input.taxYear, timestamp, 'ddmstate'),
      true,
      'state',
    );
  }

  async importCase(bytes: Uint8Array, passphrase: string): Promise<void> {
    const workspace = await this.readCase(bytes, passphrase);
    this.store.replaceImported(workspace);
  }

  async verifyCase(
    bytes: Uint8Array,
    passphrase: string,
  ): Promise<VerifiedCaseSummary> {
    const workspace = await this.readCase(bytes, passphrase);
    return {
      caseId: workspace.caseId,
      taxYear: workspace.taxYear,
      formYear: workspace.formYear,
      state: workspace.state,
    };
  }

  private async readCase(
    bytes: Uint8Array,
    passphrase: string,
  ): Promise<SessionWorkspace> {
    let serialized: string;
    try {
      serialized = decodeUtf8(bytes);
    } catch {
      throw new PortableFileError('INVALID_FILE');
    }
    const clear = parseClearCase(serialized);
    if (clear !== null) {
      return this.codec.deserializeCase(canonicalStringify(clear.payload));
    }
    const plaintext = await this.crypto.decrypt(serialized, 'case', passphrase);
    return this.codec.deserializeCase(plaintext);
  }

  private requireWorkspace(): SessionWorkspace {
    const workspace = this.store.workspace();
    if (workspace === null) {
      throw new Error('No active workspace.');
    }
    return workspace;
  }
}

export function downloadPortableArtifact(artifact: PortableArtifact): void {
  const blob = new Blob([artifact.bytes.slice().buffer], {
    type: 'application/octet-stream',
  });
  const url = URL.createObjectURL(blob);
  const anchor = document.createElement('a');
  anchor.href = url;
  anchor.download = artifact.filename;
  anchor.rel = 'noopener';
  anchor.click();
  URL.revokeObjectURL(url);
}

async function artifactFor(
  serialized: string,
  filename: string,
  encrypted: boolean,
  kind: 'case' | 'state',
): Promise<PortableArtifact> {
  const bytes = utf8(serialized);
  return {
    filename,
    bytes,
    contentSha256: await sha256Hex(bytes),
    encrypted,
    kind,
  };
}

function parseClearCase(serialized: string): ClearPortableCase | null {
  let value: unknown;
  try {
    value = JSON.parse(serialized);
  } catch {
    return null;
  }
  if (!isRecord(value) || value['magic'] !== 'DICHIARO_DA_ME_CASE_CLEAR') {
    return null;
  }
  if (value['formatVersion'] !== PORTABLE_FORMAT_VERSION) {
    throw new PortableFileError('FUTURE_VERSION');
  }
  if (
    !hasExactKeys(value, ['magic', 'formatVersion', 'warning', 'payload']) ||
    value['warning'] !== 'UNENCRYPTED_LOCAL_EXPORT' ||
    !isRecord(value['payload'])
  ) {
    throw new PortableFileError('INVALID_FILE');
  }
  return value as unknown as ClearPortableCase;
}

function portableTimestamp(): string {
  return new Date().toISOString().replace(/\.\d{3}Z$/, 'Z');
}

function caseName(
  taxYear: string,
  timestamp: string,
  extension: 'ddmcase' | 'ddmstate' | 'json',
): string {
  const compact = timestamp.replace(/[-:]/g, '').replace('T', '-').replace('Z', '');
  return `dichiaro-da-me-${taxYear}-${compact}.${extension}`;
}

function isRecord(value: unknown): value is Record<string, unknown> {
  return value !== null && typeof value === 'object' && !Array.isArray(value);
}

function hasExactKeys(
  value: Record<string, unknown>,
  expected: readonly string[],
): boolean {
  const actual = Object.keys(value).sort();
  const sortedExpected = [...expected].sort();
  return (
    actual.length === sortedExpected.length &&
    actual.every((key, index) => key === sortedExpected[index])
  );
}
