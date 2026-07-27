/**
 * Purpose: Describes non-sensitive local runtime capabilities returned by PHP.
 * Boundaries:
 * - Must never contain identity, case, document, or financial fields.
 */
export interface RuntimeInfo {
  readonly edition: 'community-local';
  readonly version: string;
  readonly phpVersion: string;
  readonly localOnly: true;
  readonly authentication: false;
  readonly persistence: 'reference-data-only';
}
