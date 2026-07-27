/**
 * Purpose: Carries safe local-intake error codes without source content or filenames.
 * Boundaries:
 * - Error text is a stable code intended for local UI translation.
 */
export class IntakeError extends Error {
  constructor(readonly code: string) {
    super(code);
    this.name = 'IntakeError';
  }
}
