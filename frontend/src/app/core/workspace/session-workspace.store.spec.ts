/**
 * Purpose: Verifies route-safe memory ownership, dirty state, and complete resource release.
 * Boundaries:
 * - Does not use browser persistence or real files.
 */
import { TestBed } from '@angular/core/testing';
import { Router, provideRouter } from '@angular/router';
import { Component } from '@angular/core';
import { SessionWorkspaceStore } from './session-workspace.store';

@Component({ template: '' })
class RouteProbeComponent {}

describe('SessionWorkspaceStore', () => {
  beforeEach(() => {
    TestBed.configureTestingModule({
      providers: [
        provideRouter([
          { path: 'one', component: RouteProbeComponent },
          { path: 'two', component: RouteProbeComponent },
        ]),
      ],
    });
  });

  it('survives route navigation but a new store starts empty', async () => {
    const store = TestBed.inject(SessionWorkspaceStore);
    const router = TestBed.inject(Router);
    const workspace = store.create({
      taxYear: '2025',
      formYear: '2026',
      ruleSetVersion: 'rules-2025.1',
    });

    await router.navigateByUrl('/one');
    await router.navigateByUrl('/two');

    expect(store.workspace()?.caseId).toBe(workspace.caseId);
    expect(new SessionWorkspaceStore().workspace()).toBeNull();
  });

  it('tracks dirty/export state and rejects invalid input or ID replacement', () => {
    const store = TestBed.inject(SessionWorkspaceStore);
    expect(() =>
      store.create({
        taxYear: '25',
        formYear: '2026',
        ruleSetVersion: 'rules',
      }),
    ).toThrow('taxYear');
    expect(() =>
      store.create({
        taxYear: '2025',
        formYear: '2026',
        ruleSetVersion: ' ',
      }),
    ).toThrow('ruleSetVersion');

    store.create({
      taxYear: '2025',
      formYear: '2026',
      ruleSetVersion: 'rules',
    });
    expect(store.dirty()).toBe(true);
    store.markExported();
    expect(store.dirty()).toBe(false);
    expect(() =>
      store.update((workspace) => ({ ...workspace, caseId: 'replacement' })),
    ).toThrow('case identifier');
  });

  it('terminates workers, zeroes buffers, and clears all references', () => {
    const store = TestBed.inject(SessionWorkspaceStore);
    const resource = { terminate: vi.fn() };
    const bytes = Uint8Array.from([7, 8, 9]);
    store.create({
      taxYear: '2025',
      formYear: '2026',
      ruleSetVersion: 'rules',
    });
    store.registerResource(resource);
    store.registerBuffer(bytes);

    store.clear();

    expect(resource.terminate).toHaveBeenCalledOnce();
    expect([...bytes]).toEqual([0, 0, 0]);
    expect(store.workspace()).toBeNull();
    expect(store.dirty()).toBe(false);
  });

  it('supports unregistering resources and validates state transitions', () => {
    const store = TestBed.inject(SessionWorkspaceStore);
    const resource = { terminate: vi.fn() };
    const bytes = Uint8Array.from([1]);
    store.create({
      taxYear: '2025',
      formYear: '2026',
      ruleSetVersion: 'rules',
    });
    const releaseResource = store.registerResource(resource);
    const releaseBuffer = store.registerBuffer(bytes);
    releaseResource();
    releaseBuffer();
    store.transition('selecting_files', 'start');
    expect(store.workspace()?.state).toBe('selecting_files');
    expect(() => store.transition('calculated')).toThrow(
      'Invalid workspace transition',
    );
    store.clear();
    expect(resource.terminate).not.toHaveBeenCalled();
    expect([...bytes]).toEqual([1]);
  });

  it('rejects updates when no workspace exists', () => {
    const store = TestBed.inject(SessionWorkspaceStore);
    expect(() => store.markExported()).toThrow('No active workspace');
    expect(() => store.update((workspace) => workspace)).toThrow(
      'No active workspace',
    );
  });
});
