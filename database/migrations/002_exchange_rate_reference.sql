-- Purpose: Adds public attributed exchange rates and seeds the validated 2025 framework release.
-- Boundaries:
-- - MyISAM only; rows contain official public observations and manifest metadata.
-- - No request, case, event, calculation, query history, identity, or imported document data.

CREATE TABLE IF NOT EXISTS ddm_exchange_rates (
    base_currency CHAR(3) NOT NULL,
    quote_currency CHAR(3) NOT NULL,
    reference_date DATE NOT NULL,
    rate_value VARCHAR(64) NOT NULL,
    source_id VARCHAR(128) NOT NULL,
    dataset_sha256 CHAR(64) NOT NULL,
    imported_at DATETIME NOT NULL,
    PRIMARY KEY (base_currency, quote_currency, reference_date),
    KEY ix_exchange_rate_date (reference_date)
) ENGINE=MyISAM DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO ddm_rule_releases (
    tax_year,
    form_year,
    rule_set_version,
    status,
    manifest_sha256,
    released_at
) VALUES (
    2025,
    2026,
    'it-2025-pf2026.0.1.0',
    'validated',
    '18996f57344d760d4c9288421075c78d705306ef0171f3b00e25e26324dc01a1',
    NULL
);
