/**
 * Purpose: Calls the same-origin stateless Quadro RT calculation endpoint.
 * Boundaries:
 * - Sends a complete request only; no case identity, cookie, or server workspace handle.
 */
import { HttpClient } from '@angular/common/http';
import { Injectable, inject } from '@angular/core';
import { Observable } from 'rxjs';
import {
  RtCalculationRequest,
  RtCalculationResponse,
} from './rt-model';

@Injectable({ providedIn: 'root' })
export class RtApiService {
  private readonly http = inject(HttpClient);

  calculate(
    request: RtCalculationRequest,
  ): Observable<RtCalculationResponse> {
    return this.http.post<RtCalculationResponse>(
      '/api/v1/tax/rt/calculate',
      request,
      { headers: { 'X-Dichiaro-Request': 'local-browser' } },
    );
  }
}
