/**
 * Purpose: Calls same-origin public rule-set and stateless exchange-rate endpoints.
 * Boundaries:
 * - Sends no source document, case identity, cookie, or server-side workspace handle.
 */
import { HttpClient } from '@angular/common/http';
import { Injectable, inject } from '@angular/core';
import { Observable } from 'rxjs';
import {
  ReferenceRateRequest,
  ReferenceRateResponse,
  RuleSetCatalogResponse,
} from './reference-data-model';

@Injectable({ providedIn: 'root' })
export class ReferenceDataApiService {
  private readonly http = inject(HttpClient);

  ruleSets(): Observable<RuleSetCatalogResponse> {
    return this.http.get<RuleSetCatalogResponse>(
      '/api/v1/reference/rule-sets',
    );
  }

  resolve(
    request: ReferenceRateRequest,
  ): Observable<ReferenceRateResponse> {
    return this.http.post<ReferenceRateResponse>(
      '/api/v1/reference/exchange-rates/resolve',
      request,
      { headers: { 'X-Dichiaro-Request': 'local-browser' } },
    );
  }
}
