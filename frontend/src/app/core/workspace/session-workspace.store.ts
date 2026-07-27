/**
 * Purpose: Owns the route-safe, memory-only workspace and its dirty/export lifecycle.
 * Responsibilities:
 * - Commit validated imports atomically and release registered volatile resources.
 * Boundaries:
 * - Never uses browser storage, cookies, HTTP, or original-file persistence.
 */
import { Injectable, computed, signal } from '@angular/core';
import {
  CreateWorkspaceInput,
  SessionWorkspace,
  WorkspaceAuditEntry,
  WorkspaceState,
  createEmptyWorkspace,
} from './workspace-model';
import { assertWorkspaceTransition } from './workspace-state-machine';

export interface TerminableResource {
  terminate(): void;
}

@Injectable({ providedIn: 'root' })
export class SessionWorkspaceStore {
  private readonly current = signal<SessionWorkspace | null>(null);
  private readonly changed = signal(false);
  private readonly resources = new Set<TerminableResource>();
  private readonly buffers = new Set<Uint8Array>();

  readonly workspace = this.current.asReadonly();
  readonly dirty = this.changed.asReadonly();
  readonly hasWorkspace = computed(() => this.current() !== null);

  create(input: CreateWorkspaceInput): SessionWorkspace {
    assertYear(input.taxYear, 'taxYear');
    assertYear(input.formYear, 'formYear');
    assertText(input.ruleSetVersion, 'ruleSetVersion');
    this.releaseResources();
    const timestamp = now();
    const workspace = appendAudit(
      createEmptyWorkspace(input, randomId(), timestamp),
      'workspace_created',
      null,
      timestamp,
    );
    this.current.set(workspace);
    this.changed.set(true);
    return workspace;
  }

  replaceImported(workspace: SessionWorkspace): void {
    this.releaseResources();
    const timestamp = now();
    this.current.set(
      appendAudit(workspace, 'workspace_imported', null, timestamp),
    );
    this.changed.set(false);
  }

  update(
    change: (workspace: SessionWorkspace) => SessionWorkspace,
    action = 'workspace_updated',
    reason: string | null = null,
  ): void {
    const current = this.requireWorkspace();
    const timestamp = now();
    const next = change(current);
    if (next.caseId !== current.caseId) {
      throw new Error('Workspace updates cannot replace the case identifier.');
    }
    this.current.set(appendAudit(next, action, reason, timestamp));
    this.changed.set(true);
  }

  transition(state: WorkspaceState, reason: string | null = null): void {
    this.update(
      (workspace) => {
        assertWorkspaceTransition(workspace.state, state);
        return { ...workspace, state };
      },
      'workspace_state_changed',
      reason,
    );
  }

  markExported(): void {
    const workspace = this.requireWorkspace();
    const timestamp = now();
    this.current.set(
      appendAudit(workspace, 'workspace_exported', null, timestamp),
    );
    this.changed.set(false);
  }

  registerResource(resource: TerminableResource): () => void {
    this.resources.add(resource);
    return () => this.resources.delete(resource);
  }

  registerBuffer(buffer: Uint8Array): () => void {
    this.buffers.add(buffer);
    return () => this.buffers.delete(buffer);
  }

  clear(): void {
    this.releaseResources();
    this.current.set(null);
    this.changed.set(false);
  }

  private requireWorkspace(): SessionWorkspace {
    const workspace = this.current();
    if (workspace === null) {
      throw new Error('No active workspace.');
    }
    return workspace;
  }

  private releaseResources(): void {
    for (const resource of this.resources) {
      resource.terminate();
    }
    for (const buffer of this.buffers) {
      buffer.fill(0);
    }
    this.resources.clear();
    this.buffers.clear();
  }
}

function appendAudit(
  workspace: SessionWorkspace,
  action: string,
  reason: string | null,
  timestamp: string,
): SessionWorkspace {
  const entry: WorkspaceAuditEntry = {
    auditId: randomId(),
    actor: 'local-session',
    action,
    occurredAtLocal: timestamp,
    reason,
  };
  return {
    ...workspace,
    updatedAtLocal: timestamp,
    workspaceAudit: [...workspace.workspaceAudit, entry],
  };
}

function now(): string {
  return new Date().toISOString().replace(/\.\d{3}Z$/, 'Z');
}

function randomId(): string {
  return crypto.randomUUID();
}

function assertYear(value: string, field: string): void {
  if (!/^\d{4}$/.test(value)) {
    throw new Error(`${field} must contain four digits.`);
  }
}

function assertText(value: string, field: string): void {
  if (value.trim() === '') {
    throw new Error(`${field} must not be empty.`);
  }
}
