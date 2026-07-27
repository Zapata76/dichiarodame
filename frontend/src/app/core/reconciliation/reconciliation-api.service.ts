/**
 * Purpose: Calls the three same-origin, stateless reconciliation endpoints.
 * Responsibilities:
 * - Keep fiscal payload HTTP access outside visual components.
 * Boundaries:
 * - Adds no identity, persistence, cookies, filenames, or server-side workspace handle.
 */
import { HttpClient } from '@angular/common/http';
import { Injectable, inject } from '@angular/core';
import { Observable, forkJoin } from 'rxjs';
import {
  CanonicalWorkspaceRequest,
  LotsBuildResult,
  ReconciliationResult,
  ReconciliationRunBundle,
  WorkspaceValidationResult,
} from './reconciliation-model';

@Injectable({ providedIn: 'root' })
export class ReconciliationApiService {
  private readonly http = inject(HttpClient);
  private readonly options = {
    headers: { 'X-Dichiaro-Request': 'local-browser' },
  } as const;

  validate(
    request: CanonicalWorkspaceRequest,
  ): Observable<WorkspaceValidationResult> {
    return this.http.post<WorkspaceValidationResult>(
      '/api/v1/workspace/validate',
      request,
      this.options,
    );
  }

  reconcile(
    request: CanonicalWorkspaceRequest,
  ): Observable<ReconciliationResult> {
    return this.http.post<ReconciliationResult>(
      '/api/v1/reconciliation/run',
      request,
      this.options,
    );
  }

  buildLots(request: CanonicalWorkspaceRequest): Observable<LotsBuildResult> {
    return this.http.post<LotsBuildResult>(
      '/api/v1/lots/build',
      request,
      this.options,
    );
  }

  run(
    request: CanonicalWorkspaceRequest,
  ): Observable<ReconciliationRunBundle> {
    return forkJoin({
      validation: this.validate(request),
      reconciliation: this.reconcile(request),
      lots: this.buildLots(request),
    });
  }
}
