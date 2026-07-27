/**
 * Purpose: Transfers user-selected bytes to a dedicated worker and returns local outcomes.
 * Responsibilities:
 * - Keep original names outside worker messages and terminate workers after each task.
 * Boundaries:
 * - Performs no HTTP, persistence, multipart encoding, or source-content logging.
 */
import { Injectable, InjectionToken, inject } from '@angular/core';
import { SessionWorkspaceStore } from '../workspace/session-workspace.store';
import { IntakeError } from './intake-error';
import {
  IntakeOutcome,
  IntakeWorkerResponse,
  MAXIMUM_SOURCE_BYTES,
} from './intake-types';

export const INTAKE_WORKER_FACTORY = new InjectionToken<() => Worker>(
  'INTAKE_WORKER_FACTORY',
  {
    providedIn: 'root',
    factory: () => () =>
      new Worker(new URL('./intake.worker', import.meta.url), { type: 'module' }),
  },
);

@Injectable({ providedIn: 'root' })
export class BrowserFileIntakeService {
  private readonly createWorker = inject(INTAKE_WORKER_FACTORY);
  private readonly store = inject(SessionWorkspaceStore);

  async process(file: File): Promise<IntakeOutcome> {
    if (file.size === 0 || file.size > MAXIMUM_SOURCE_BYTES) {
      throw new IntakeError('FILE_SIZE_LIMIT');
    }
    const bytes = await file.arrayBuffer();
    const requestId = crypto.randomUUID();
    const extension = extensionOf(file.name);
    const worker = this.createWorker();
    return new Promise<IntakeOutcome>((resolve, reject) => {
      let finished = false;
      let unregister = (): void => undefined;
      const finish = (): boolean => {
        if (finished) {
          return false;
        }
        finished = true;
        unregister();
        worker.terminate();
        return true;
      };
      unregister = this.store.registerResource({
        terminate: () => {
          if (finish()) {
            reject(new IntakeError('WORKER_CANCELLED'));
          }
        },
      });
      worker.onmessage = ({ data }: MessageEvent<IntakeWorkerResponse>) => {
        if (
          (data.ok && data.outcome.requestId !== requestId) ||
          (!data.ok && data.failure.requestId !== requestId)
        ) {
          if (finish()) {
            reject(new IntakeError('WORKER_RESPONSE_MISMATCH'));
          }
          return;
        }
        if (!finish()) {
          return;
        }
        if (data.ok) {
          resolve(data.outcome);
        } else {
          reject(new IntakeError(data.failure.errorCode));
        }
      };
      worker.onerror = () => {
        if (finish()) {
          reject(new IntakeError('WORKER_EXECUTION_FAILED'));
        }
      };
      try {
        worker.postMessage(
          {
            requestId,
            bytes,
            extension,
            declaredMediaType: file.type,
          },
          [bytes],
        );
      } catch {
        if (finish()) {
          reject(new IntakeError('WORKER_EXECUTION_FAILED'));
        }
      }
    });
  }
}

function extensionOf(name: string): string {
  const match = name.toLowerCase().match(/\.([a-z0-9]+)$/);
  return match?.[1] ?? '';
}
