/**
 * Purpose: Retrieves non-sensitive runtime diagnostics from the local PHP API.
 * Responsibilities:
 * - Keep HttpClient access outside visual components.
 * - Request only same-origin runtime metadata.
 * Boundaries:
 * - Must not send files, filenames, workspace state, or fiscal payloads.
 */
import { HttpClient } from '@angular/common/http';
import { Injectable, inject } from '@angular/core';
import { Observable } from 'rxjs';
import { RuntimeInfo } from './runtime-info';

@Injectable({ providedIn: 'root' })
export class RuntimeApiService {
  private readonly http = inject(HttpClient);

  getRuntime(): Observable<RuntimeInfo> {
    return this.http.get<RuntimeInfo>('/api/v1/runtime');
  }
}
