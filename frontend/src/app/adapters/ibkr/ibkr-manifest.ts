/**
 * Purpose: Publishes the reviewed IBKR Flex formats, capabilities, and unsupported cases.
 * Boundaries:
 * - The manifest is descriptive and contains no credentials, endpoints, or fiscal claims.
 */
import { AdapterManifest } from '../../domain/ports/source-adapter';

export const IBKR_ADAPTER_MANIFEST: AdapterManifest = {
  schemaVersion: '1.0.0',
  adapterId: 'ibkr-flex',
  adapterVersion: '1.0.0',
  formats: [
    {
      formatId: 'ibkr-flex-csv',
      versions: ['flex-v1'],
      mediaTypes: ['text/csv', 'text/plain', 'application/octet-stream'],
    },
    {
      formatId: 'ibkr-flex-xml',
      versions: ['flex-v1'],
      mediaTypes: ['application/xml', 'text/xml', 'application/octet-stream'],
    },
  ],
  capabilities: [
    'trades',
    'dividends',
    'interest',
    'withholding_taxes',
    'fees',
    'cash',
    'fx',
    'transfers',
    'corporate_actions',
    'positions',
  ],
  unsupportedCases: [
    'complex_or_unknown_corporate_action',
    'option_exercise_or_assignment_without_complete_lineage',
    'unrecognized_cash_transaction_type',
    'pdf_or_ocr_source',
  ],
  dataLocality: 'browser-only',
};
