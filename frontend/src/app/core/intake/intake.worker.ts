/**
 * Purpose: Runs hostile document hashing and parsing outside the Angular main thread.
 * Boundaries:
 * - Receives transferable bytes without filenames and performs no network or persistence.
 */
/// <reference lib="webworker" />
import { IntakeError } from './intake-error';
import { processIntakeRequest } from './intake-processor';
import { IntakeRequest, IntakeWorkerResponse } from './intake-types';

addEventListener('message', ({ data }: MessageEvent<IntakeRequest>) => {
  void respond(data);
});

async function respond(request: IntakeRequest): Promise<void> {
  let response: IntakeWorkerResponse;
  try {
    response = { ok: true, outcome: await processIntakeRequest(request) };
  } catch (error) {
    response = {
      ok: false,
      failure: {
        requestId: request.requestId,
        errorCode:
          error instanceof IntakeError || error instanceof Error
            ? safeCode(error.message)
            : 'FILE_PROCESSING_FAILED',
      },
    };
  }
  postMessage(response);
}

function safeCode(value: string): string {
  return /^[A-Z0-9_:.-]{1,120}$/.test(value)
    ? value.split(':', 1)[0]
    : 'FILE_PROCESSING_FAILED';
}
