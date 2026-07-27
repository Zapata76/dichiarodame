-- Purpose: Creates public schema-version and annual rule-release reference tables.
-- Boundaries:
-- - Every table uses MyISAM and utf8mb4.
-- - No user, account, document, case, event, calculation, or export data is stored.

CREATE TABLE IF NOT EXISTS ddm_schema_versions (
    version VARCHAR(64) NOT NULL,
    checksum_sha256 CHAR(64) NOT NULL,
    applied_at DATETIME NOT NULL,
    PRIMARY KEY (version)
) ENGINE=MyISAM DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS ddm_rule_releases (
    tax_year SMALLINT UNSIGNED NOT NULL,
    form_year SMALLINT UNSIGNED NOT NULL,
    rule_set_version VARCHAR(64) NOT NULL,
    status VARCHAR(24) NOT NULL,
    manifest_sha256 CHAR(64) NOT NULL,
    released_at DATETIME NULL,
    UNIQUE KEY uq_rule_release (tax_year, form_year, rule_set_version)
) ENGINE=MyISAM DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
