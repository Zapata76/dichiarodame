/**
 * Purpose: Calls the same-origin stateless Quadro RW calculation endpoint.
 * Boundaries:
 * - Sends a complete request only; no identity, cookie, or server workspace handle.
 */
import { HttpClient } from '@angular/common/http';
import { Injectable, inject } from '@angular/core';
import { Observable } from 'rxjs';
import {
  RwCalculationRequest,
  RwCalculationResponse,
} from './rw-model';

@Injectable({ providedIn: 'root' })
export class RwApiService {
  private readonly http = inject(HttpClient);

  calculate(request: RwCalculationRequest): Observable<RwCalculationResponse> {
    return this.http.post<RwCalculationResponse>(
      '/api/v1/tax/rw/calculate',
      request,
      { headers: { 'X-Dichiaro-Request': 'local-browser' } },
    );
  }
}
