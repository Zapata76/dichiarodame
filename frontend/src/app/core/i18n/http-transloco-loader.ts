/**
 * Purpose: Loads locally bundled translation catalogs for Transloco.
 * Responsibilities:
 * - Resolve only same-origin JSON catalogs under /i18n.
 * Boundaries:
 * - Must not load translations from a CDN or persist language state.
 */
import { HttpClient } from '@angular/common/http';
import { Injectable, inject } from '@angular/core';
import { Translation, TranslocoLoader } from '@jsverse/transloco';
import { Observable } from 'rxjs';

@Injectable({ providedIn: 'root' })
export class HttpTranslocoLoader implements TranslocoLoader {
  private readonly http = inject(HttpClient);

  getTranslation(language: string): Observable<Translation> {
    if (!/^(?:it|en)$/.test(language)) {
      throw new Error('Unsupported local translation catalog.');
    }
    return this.http.get<Translation>(`/i18n/${language}.json`);
  }
}
