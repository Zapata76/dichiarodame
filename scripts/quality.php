<?php

declare(strict_types=1);

/**
 * Purpose: Provides the command-line entry point for repository policy checks.
 * Responsibilities:
 * - Execute one named check or the complete deterministic check set.
 * - Print findings and return a truthful process exit code.
 * Boundaries:
 * - Must not modify source, reports, dependencies, or user-owned files.
 */

use DichiaroDaMe\Quality\ProjectQuality;
use DichiaroDaMe\Quality\RepositoryFiles;

require dirname(__DIR__) . '/vendor/autoload.php';

$allChecks = [
    'php74_compat',
    'file_limits',
    'function_limits',
    'purpose_headers',
    'architecture',
    'no_float',
    'pii',
    'myisam',
    'no_financial_tables',
    'no_auth_billing',
    'no_php_session',
    'no_pwa',
    'no_temp_exports',
    'no_filesystem_writes',
    'redacted_logging',
    'release_profile',
    'local_only',
    'no_skipped_tests',
    'no_todo',
];
$requested = isset($argv[1]) ? (string) $argv[1] : 'all';
$checks = $requested === 'all' ? $allChecks : [$requested];
$quality = new ProjectQuality(new RepositoryFiles(dirname(__DIR__)));
$failed = false;

foreach ($checks as $check) {
    $findings = $quality->run($check);
    if ($findings === []) {
        fwrite(STDOUT, sprintf("%s: PASS\n", $check));
        continue;
    }
    $failed = true;
    fwrite(STDERR, sprintf("%s: FAIL\n- %s\n", $check, implode("\n- ", $findings)));
}

exit($failed ? 1 : 0);
