/**
 * Purpose: Represents typed, payload-safe failures in browser-side domain contracts.
 * Boundaries:
 * - Context contains only structural field/invariant labels, never source values.
 */
export type DomainErrorCode =
  | 'INVALID_DOMAIN_VALUE'
  | 'UNSUPPORTED_RECORD'
  | 'ADAPTER_CONTRACT_VIOLATION';

export class DomainError extends Error {
  constructor(
    readonly code: DomainErrorCode,
    message: string,
    readonly safeContext: Readonly<Record<string, string>> = {},
  ) {
    super(message);
    this.name = 'DomainError';
  }
}
