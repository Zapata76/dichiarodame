/**
 * Purpose: Calls the same-origin stateless Quadro RM calculation endpoint.
 * Boundaries:
 * - Sends a complete request only; no case identity, cookie, or server workspace handle.
 */
import { HttpClient } from '@angular/common/http';
import { Injectable, inject } from '@angular/core';
import { Observable } from 'rxjs';
import {
  RmCalculationRequest,
  RmCalculationResponse,
} from './rm-model';

@Injectable({ providedIn: 'root' })
export class RmApiService {
  private readonly http = inject(HttpClient);

  calculate(
    request: RmCalculationRequest,
  ): Observable<RmCalculationResponse> {
    return this.http.post<RmCalculationResponse>(
      '/api/v1/tax/rm/calculate',
      request,
      { headers: { 'X-Dichiaro-Request': 'local-browser' } },
    );
  }
}
