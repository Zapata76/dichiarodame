/**
 * Purpose: Warns about closing or refreshing only while the volatile workspace is dirty.
 * Boundaries:
 * - Does not persist data or customize browser-controlled warning text.
 */
import { Injectable, OnDestroy, inject } from '@angular/core';
import { SessionWorkspaceStore } from './session-workspace.store';

@Injectable({ providedIn: 'root' })
export class BeforeUnloadService implements OnDestroy {
  private readonly store = inject(SessionWorkspaceStore);
  private started = false;

  start(): void {
    if (!this.started) {
      window.addEventListener('beforeunload', this.handle);
      this.started = true;
    }
  }

  ngOnDestroy(): void {
    if (this.started) {
      window.removeEventListener('beforeunload', this.handle);
      this.started = false;
    }
  }

  readonly handle = (event: BeforeUnloadEvent): void => {
    if (this.store.dirty()) {
      event.preventDefault();
      event.returnValue = true;
    }
  };
}
