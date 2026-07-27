/**
 * Purpose: Verifies the same-origin, metadata-only runtime API contract.
 * Boundaries:
 * - Uses Angular's in-memory HTTP testing backend.
 */
import { provideHttpClient } from '@angular/common/http';
import {
  HttpTestingController,
  provideHttpClientTesting,
} from '@angular/common/http/testing';
import { TestBed } from '@angular/core/testing';
import { RuntimeApiService } from './runtime-api.service';
import { RuntimeInfo } from './runtime-info';

describe('RuntimeApiService', () => {
  let service: RuntimeApiService;
  let http: HttpTestingController;

  beforeEach(() => {
    TestBed.configureTestingModule({
      providers: [
        RuntimeApiService,
        provideHttpClient(),
        provideHttpClientTesting(),
      ],
    });
    service = TestBed.inject(RuntimeApiService);
    http = TestBed.inject(HttpTestingController);
  });

  afterEach(() => http.verify());

  it('requests runtime metadata without a body', () => {
    const runtime: RuntimeInfo = {
      edition: 'community-local',
      version: '0.1.0-alpha.0',
      phpVersion: '7.4.33',
      localOnly: true,
      authentication: false,
      persistence: 'reference-data-only',
    };
    service.getRuntime().subscribe((value) => expect(value).toEqual(runtime));

    const request = http.expectOne('/api/v1/runtime');
    expect(request.request.method).toBe('GET');
    expect(request.request.body).toBeNull();
    request.flush(runtime);
  });
});
