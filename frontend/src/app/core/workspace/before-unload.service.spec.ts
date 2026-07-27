/**
 * Purpose: Verifies close/refresh warnings are raised only for unexported changes.
 * Boundaries:
 * - Uses a synthetic event and does not trigger a real navigation.
 */
import { TestBed } from '@angular/core/testing';
import { BeforeUnloadService } from './before-unload.service';
import { SessionWorkspaceStore } from './session-workspace.store';

describe('BeforeUnloadService', () => {
  it('prevents unload only while dirty and installs idempotently', () => {
    const store = TestBed.inject(SessionWorkspaceStore);
    const service = TestBed.inject(BeforeUnloadService);
    const add = vi.spyOn(window, 'addEventListener');
    service.start();
    service.start();
    expect(add).toHaveBeenCalledTimes(1);

    const clean = syntheticEvent();
    service.handle(clean.event);
    expect(clean.preventDefault).not.toHaveBeenCalled();

    store.create({
      taxYear: '2025',
      formYear: '2026',
      ruleSetVersion: 'rules',
    });
    const dirty = syntheticEvent();
    service.handle(dirty.event);
    expect(dirty.preventDefault).toHaveBeenCalledOnce();

    store.markExported();
    const exported = syntheticEvent();
    service.handle(exported.event);
    expect(exported.preventDefault).not.toHaveBeenCalled();
    service.ngOnDestroy();
  });
});

function syntheticEvent(): {
  event: BeforeUnloadEvent;
  preventDefault: ReturnType<typeof vi.fn>;
} {
  const preventDefault = vi.fn();
  const event = {
    preventDefault,
    returnValue: false,
  } as unknown as BeforeUnloadEvent;
  return { event, preventDefault };
}
