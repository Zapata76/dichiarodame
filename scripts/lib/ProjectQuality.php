<?php

declare(strict_types=1);

/**
 * Purpose: Runs repository quality, privacy, and architecture policy checks.
 * Responsibilities:
 * - Map stable check names to deterministic repository scans.
 * - Return concrete findings and avoid claiming tests that were not executed.
 * Boundaries:
 * - Must not mutate application source or inspect user-owned files.
 */

namespace DichiaroDaMe\Quality;

final class ProjectQuality
{
    /** @var RepositoryFiles */
    private $files;

    public function __construct(RepositoryFiles $files)
    {
        $this->files = $files;
    }

    /**
     * @return list<string>
     */
    public function run(string $check): array
    {
        switch ($check) {
            case 'file_limits':
                return $this->fileLimits();
            case 'function_limits':
                return $this->functionLimits();
            case 'purpose_headers':
                return $this->purposeHeaders();
            case 'architecture':
                return (new ArchitecturePolicy($this->files))->check();
            case 'no_float':
                return $this->forbiddenSourcePatterns('Float', [
                    'PHP float declaration/cast' => '/\bfloat\b|\(float\)/i',
                    'financial TypeScript number' => '/\b(?:amount|quantity|rate|percentage)\??:\s*number\b/i',
                ], ['backend/src', 'frontend/src']);
            case 'pii':
                return $this->pii();
            case 'myisam':
                return $this->sqlPolicy(true);
            case 'no_financial_tables':
                return $this->sqlPolicy(false);
            case 'no_auth_billing':
                return $this->noAuthBilling();
            case 'no_php_session':
                return $this->forbiddenSourcePatterns('PHP session/upload', [
                    'session_start' => '/\bsession_start\s*\(/',
                    'session superglobal' => '/\$_SESSION\b/',
                    'file upload superglobal' => '/\$_FILES\b/',
                ], ['backend/src', 'backend/public']);
            case 'no_pwa':
                return $this->forbiddenSourcePatterns('PWA', [
                    'service worker registration' =>
                        '/serviceWorker\.register|provideServiceWorker|ServiceWorkerModule/',
                    'Angular PWA package' => '/@angular\/pwa|@angular\/service-worker/',
                    'installable manifest' => '/manifest\.webmanifest|ngsw-config/',
                ], ['package.json', 'frontend']);
            case 'no_temp_exports':
                return $this->forbiddenSourcePatterns('Temporary export', [
                    'temporary file API' => '/\b(?:tmpfile|tempnam)\s*\(/',
                    'temporary directory' => '/\bsys_get_temp_dir\s*\(/',
                ], ['backend/src']);
            case 'no_filesystem_writes':
                return $this->forbiddenSourcePatterns('Application filesystem write', [
                    'file write API' => '/\b(?:file_put_contents|fwrite|mkdir|rename|unlink)\s*\(/',
                    'writable fopen mode' => '/\bfopen\s*\([^,\r\n]+,\s*[\'"][waxc]/i',
                ], ['backend/src', 'backend/public']);
            case 'redacted_logging':
                return $this->redactedLogging();
            case 'release_profile':
                return $this->releaseProfile();
            case 'local_only':
                return $this->localOnly();
            case 'no_skipped_tests':
                return $this->forbiddenSourcePatterns('Skipped mandatory test', [
                    'JavaScript skipped/todo test' => '/\b(?:it|test|describe)\.(?:skip|todo)\s*\(/',
                    'PHP skipped test' => '/markTestSkipped\s*\(/',
                ], ['backend/tests', 'frontend/src']);
            case 'no_todo':
                return $this->forbiddenSourcePatterns('Unresolved TODO', [
                    'TODO marker' => '/\b(?:TODO|FIXME|HACK)\b/',
                ], ['backend/src', 'frontend/src']);
            case 'php74_compat':
                return $this->php74Compatibility();
            default:
                return ['Unknown quality check: ' . $check];
        }
    }

    /**
     * @return list<string>
     */
    private function fileLimits(): array
    {
        $findings = [];
        $paths = $this->files->collect(
            ['backend', 'frontend/src', 'frontend/tools', 'scripts'],
            ['php', 'ts', 'mjs', 'html']
        );
        foreach ($paths as $path) {
            $relative = $this->files->relative($path);
            $lines = SourcePolicy::lineCount((string) file_get_contents($path));
            $limit = SourcePolicy::hardFileLimit($relative);
            if ($lines > $limit) {
                $findings[] = sprintf('%s has %d lines (hard cap %d)', $relative, $lines, $limit);
            }
        }
        return $findings;
    }

    /**
     * @return list<string>
     */
    private function functionLimits(): array
    {
        $findings = [];
        foreach ($this->files->collect(['backend', 'scripts'], ['php']) as $path) {
            $source = (string) file_get_contents($path);
            foreach (SourcePolicy::phpFunctionLengths($source) as $function) {
                if ($function['lines'] > 90) {
                    $findings[] = sprintf(
                        '%s::%s has %d lines (hard cap 90)',
                        $this->files->relative($path),
                        $function['name'],
                        $function['lines']
                    );
                }
            }
        }
        return $findings;
    }

    /**
     * @return list<string>
     */
    private function purposeHeaders(): array
    {
        $findings = [];
        $paths = $this->files->collect(
            ['backend/src', 'frontend/src', 'frontend/tools', 'scripts'],
            ['php', 'ts', 'mjs', 'scss', 'html']
        );
        foreach ($paths as $path) {
            $extension = strtolower((string) pathinfo($path, PATHINFO_EXTENSION));
            if (!SourcePolicy::hasPurposeHeader((string) file_get_contents($path), $extension)) {
                $findings[] = 'Missing purpose header: ' . $this->files->relative($path);
            }
        }
        return $findings;
    }

    /**
     * @param array<string,string> $patterns
     * @param list<string> $roots
     * @return list<string>
     */
    private function forbiddenSourcePatterns(string $label, array $patterns, array $roots): array
    {
        $findings = [];
        foreach ($this->files->collect($roots, ['json', 'php', 'ts', 'mjs', 'html', 'xml', 'yml', 'yaml']) as $path) {
            $matches = SourcePolicy::matchingPatterns((string) file_get_contents($path), $patterns);
            foreach ($matches as $match) {
                $findings[] = sprintf('%s %s: %s', $label, $match, $this->files->relative($path));
            }
        }
        return $findings;
    }

    /**
     * @return list<string>
     */
    private function pii(): array
    {
        $findings = [];
        foreach ($this->files->collect(['shared/fixtures', 'backend/tests', 'frontend/src'], []) as $path) {
            $source = (string) file_get_contents($path);
            foreach (SourcePolicy::piiKinds($source) as $kind) {
                $findings[] = sprintf('%s in %s', $kind, $this->files->relative($path));
            }
        }
        return $findings;
    }

    /**
     * @return list<string>
     */
    private function sqlPolicy(bool $requireMyIsam): array
    {
        $findings = [];
        $forbidden = '/\bddm_(?:users|accounts|sessions|payments|subscriptions|'
            . 'tax_cases|documents|raw_records|canonical_events|tax_lots|adjustments|'
            . 'calculations|exports)\b/i';
        foreach ($this->files->collect(['database'], ['sql']) as $path) {
            $source = (string) file_get_contents($path);
            if ($requireMyIsam && preg_match_all('/CREATE\s+TABLE[\s\S]*?;/i', $source, $statements)) {
                foreach ($statements[0] as $statement) {
                    if (preg_match('/ENGINE\s*=\s*MyISAM/i', $statement) !== 1) {
                        $findings[] = 'CREATE TABLE without MyISAM: ' . $this->files->relative($path);
                    }
                }
            }
            if (!$requireMyIsam && preg_match($forbidden, $source) === 1) {
                $findings[] = 'Forbidden financial/personal table: ' . $this->files->relative($path);
            }
        }
        return $findings;
    }

    /**
     * @return list<string>
     */
    private function noAuthBilling(): array
    {
        $findings = [];
        $paths = $this->files->collect([
            'backend/src',
            'frontend/src',
            'database',
            'composer.json',
            'package.json',
        ]);
        foreach ($paths as $path) {
            $relative = $this->files->relative($path);
            $forbiddenPath = '#/(?:Auth|Users|Accounts|Payments|Subscriptions|'
                . 'Billing|Hosted|Tenancy)/#i';
            if (preg_match($forbiddenPath, '/' . $relative . '/') === 1) {
                $findings[] = 'Forbidden module path: ' . $relative;
            }
            $matches = SourcePolicy::matchingPatterns((string) file_get_contents($path), [
                'identity/payment route' => '#[\'"]/(?:login|logout|register|account|billing|payment)s?(?:[/?\'"]|$)#i',
                'identity/payment table' => '/\bddm_(?:users|accounts|sessions|payments|subscriptions)\b/i',
                'identity SDK' => '/"(?:auth0|passport|firebase-auth|stripe|braintree)[^"]*"/i',
            ]);
            foreach ($matches as $match) {
                $findings[] = $match . ': ' . $relative;
            }
        }
        return $findings;
    }

    /**
     * @return list<string>
     */
    private function localOnly(): array
    {
        $findings = $this->forbiddenSourcePatterns('Public bind', [
            '0.0.0.0 listener' => '/(?:--host|listen|bind|ports?)[^\r\n]*0\.0\.0\.0/i',
        ], ['package.json', 'frontend/package.json', 'scripts', 'docker-compose.yml']);
        $package = (string) file_get_contents(dirname(__DIR__, 2) . '/frontend/package.json');
        if (strpos($package, 'ng serve --host 127.0.0.1') === false) {
            $findings[] = 'Frontend start script is not pinned to 127.0.0.1.';
        }
        return $findings;
    }

    /**
     * @return list<string>
     */
    private function redactedLogging(): array
    {
        $path = dirname(__DIR__, 2) . '/backend/src/Kernel/Middleware/RedactedRequestLogger.php';
        $source = (string) file_get_contents($path);
        $findings = [];
        foreach (['method=%s', 'path=%s', 'status=%d', 'duration_ms=%d'] as $required) {
            if (strpos($source, $required) === false) {
                $findings[] = 'Logger allowlist field missing: ' . $required;
            }
        }
        foreach (['$request->body(', '$request->header(', '$_GET', '$_POST', '$_FILES'] as $forbidden) {
            if (stripos($source, $forbidden) !== false) {
                $findings[] = 'Logger may access a forbidden payload field: ' . $forbidden;
            }
        }
        return $findings;
    }

    /**
     * @return list<string>
     */
    private function releaseProfile(): array
    {
        $path = dirname(__DIR__, 2) . '/scripts/start-backend.ps1';
        $source = (string) file_get_contents($path);
        $findings = [];
        $settings = [
            'display_errors=Off',
            'log_errors=On',
            'xdebug.mode=off',
            'xdebug.start_with_request=no',
        ];
        foreach ($settings as $setting) {
            if (strpos($source, $setting) === false) {
                $findings[] = 'Release PHP setting missing: ' . $setting;
            }
        }
        return $findings;
    }

    /**
     * @return list<string>
     */
    private function php74Compatibility(): array
    {
        if (PHP_VERSION_ID < 70433 || PHP_VERSION_ID >= 80000) {
            return ['Compatibility check must run on PHP 7.4.33; current: ' . PHP_VERSION];
        }
        $findings = [];
        foreach ($this->files->collect(['backend', 'scripts'], ['php']) as $path) {
            $output = [];
            $exitCode = 0;
            exec(
                escapeshellarg(PHP_BINARY) . ' -l ' . escapeshellarg($path),
                $output,
                $exitCode
            );
            if ($exitCode !== 0) {
                $findings[] = 'PHP 7.4 syntax failure: ' . $this->files->relative($path);
            }
        }
        return $findings;
    }
}
