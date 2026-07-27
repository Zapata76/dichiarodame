/**
 * Purpose: Verifies filename confinement and transferable worker lifecycle.
 * Boundaries:
 * - Uses a fake Worker and never opens a network connection or real file handle.
 */
import { TestBed } from '@angular/core/testing';
import { SessionWorkspaceStore } from '../workspace/session-workspace.store';
import {
  BrowserFileIntakeService,
  INTAKE_WORKER_FACTORY,
} from './browser-file-intake.service';
import { IntakeOutcome, IntakeWorkerResponse } from './intake-types';

describe('BrowserFileIntakeService', () => {
  let worker: FakeWorker;
  let service: BrowserFileIntakeService;
  let store: SessionWorkspaceStore;

  beforeEach(() => {
    worker = new FakeWorker();
    TestBed.configureTestingModule({
      providers: [
        {
          provide: INTAKE_WORKER_FACTORY,
          useValue: () => worker as unknown as Worker,
        },
      ],
    });
    service = TestBed.inject(BrowserFileIntakeService);
    store = TestBed.inject(SessionWorkspaceStore);
  });

  it('keeps the original name browser-side and transfers only bytes and metadata', async () => {
    const pending = service.process(localFile('private-original-name.csv'));
    await Promise.resolve();
    const request = worker.message as Record<string, unknown>;
    expect(JSON.stringify(request)).not.toContain('private-original-name');
    expect(request['extension']).toBe('csv');
    expect(worker.transfer).toEqual([request['bytes']]);
    worker.reply({ ok: true, outcome: emptyOutcome(String(request['requestId'])) });

    await expect(pending).resolves.toMatchObject({ formatId: 'ibkr-flex-csv' });
    expect(worker.terminated).toBe(1);
  });

  it('rejects mismatched responses and releases the worker', async () => {
    const pending = service.process(localFile('report.xml'));
    await Promise.resolve();
    worker.reply({ ok: true, outcome: emptyOutcome('another-request') });

    await expect(pending).rejects.toMatchObject({
      code: 'WORKER_RESPONSE_MISMATCH',
    });
    expect(worker.terminated).toBe(1);
  });

  it('rejects an empty file before allocating a worker payload', async () => {
    const file = { ...localFile('empty.csv'), size: 0 } as File;

    await expect(service.process(file)).rejects.toMatchObject({
      code: 'FILE_SIZE_LIMIT',
    });
    expect(worker.message).toBeUndefined();
  });

  it('registers the worker for immediate volatile-workspace cleanup', async () => {
    const pending = service.process(localFile('report.csv'));
    await Promise.resolve();
    store.clear();
    expect(worker.terminated).toBe(1);

    await expect(pending).rejects.toMatchObject({ code: 'WORKER_CANCELLED' });
  });
});

class FakeWorker {
  onmessage: ((event: MessageEvent<IntakeWorkerResponse>) => void) | null = null;
  onerror: (() => void) | null = null;
  message: unknown;
  transfer: readonly Transferable[] = [];
  terminated = 0;

  postMessage(message: unknown, transfer: readonly Transferable[]): void {
    this.message = message;
    this.transfer = transfer;
  }

  terminate(): void {
    this.terminated += 1;
  }

  reply(response: IntakeWorkerResponse): void {
    this.onmessage?.({ data: response } as MessageEvent<IntakeWorkerResponse>);
  }

  fail(): void {
    this.onerror?.();
  }
}

function localFile(name: string): File {
  const bytes = Uint8Array.from(new TextEncoder().encode('synthetic'));
  return {
    name,
    type: name.endsWith('.xml') ? 'application/xml' : 'text/csv',
    size: bytes.byteLength,
    arrayBuffer: async () => bytes.buffer,
  } as File;
}

function emptyOutcome(requestId: string): IntakeOutcome {
  return {
    requestId,
    document: {
      schemaVersion: '1.0.0',
      documentId: 'doc.synthetic',
      contentSha256: 'a'.repeat(64),
      role: 'activity',
      adapterId: 'ibkr-flex',
      adapterVersion: '1.0.0',
    },
    records: [],
    events: [],
    instruments: [],
    unsupportedRecords: [],
    formatId: 'ibkr-flex-csv',
    formatVersion: 'flex-v1',
    role: 'activity',
    warnings: [],
    elapsedMilliseconds: 1,
  };
}
