<?php

declare(strict_types=1);

/**
 * Purpose: Enforces dependency directions across PHP and Angular source layers.
 * Responsibilities:
 * - Reject frameworks/ORMs, controller SQL, visual HTTP, and domain I/O.
 * - Reject broker-to-tax and tax-to-infrastructure coupling as modules appear.
 * Boundaries:
 * - Performs static repository checks and never loads application/user data.
 */

namespace DichiaroDaMe\Quality;

final class ArchitecturePolicy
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
    public function check(): array
    {
        $findings = [];
        $composerPath = dirname(__DIR__, 2) . '/composer.json';
        $composer = is_file($composerPath) ? (string) file_get_contents($composerPath) : '';
        $frameworkPattern = '/"(?:symfony\/framework-bundle|laravel\/framework|'
            . 'slim\/slim|doctrine\/orm)"/i';
        if (preg_match($frameworkPattern, $composer) === 1) {
            $findings[] = 'Forbidden PHP framework or ORM package.';
        }
        foreach ($this->files->collect(['backend/src'], ['php']) as $path) {
            $relative = $this->files->relative($path);
            $source = (string) file_get_contents($path);
            if (
                strpos($relative, 'backend/src/Domain/') === 0
                && self::hasForbiddenPhpDomainDependency($source)
            ) {
                $findings[] = 'Domain I/O dependency: ' . $relative;
            }
            $hasSql = preg_match(
                '/\b(?:SELECT|INSERT|UPDATE|DELETE|CREATE TABLE)\b/i',
                $source
            ) === 1;
            if (strpos($relative, '/Controller/') !== false && $hasSql) {
                $findings[] = 'SQL in controller: ' . $relative;
            }
            $hasTaxIo = preg_match(
                '/\b(?:PDO|Kernel\\\\|Http\\\\|Ibkr|Degiro)\b/i',
                $source
            ) === 1;
            if (strpos($relative, 'backend/src/Tax/') === 0 && $hasTaxIo) {
                $findings[] = 'Tax infrastructure/broker dependency: ' . $relative;
            }
        }
        foreach ($this->files->collect(['frontend/src/app/features'], ['ts']) as $path) {
            $relative = $this->files->relative($path);
            $source = (string) file_get_contents($path);
            $hasVisualHttp = preg_match(
                '/(?:import[^\r\n]*HttpClient|\binject\s*\(\s*HttpClient|:\s*HttpClient)/',
                $source
            ) === 1;
            if (preg_match('/\.component\.ts$/', $relative) === 1 && $hasVisualHttp) {
                $findings[] = 'HttpClient in visual component: ' . $relative;
            }
        }
        foreach ($this->files->collect(['frontend/src/app/domain'], ['ts']) as $path) {
            $relative = $this->files->relative($path);
            $source = (string) file_get_contents($path);
            if (self::hasForbiddenTypeScriptDomainDependency($source)) {
                $findings[] = 'TypeScript domain infrastructure dependency: ' . $relative;
            }
        }
        foreach ($this->files->collect(['frontend/src/app/adapters'], ['ts']) as $path) {
            $relative = $this->files->relative($path);
            $source = (string) file_get_contents($path);
            if (preg_match('#from\s+[\'"][^\'"]*/(?:tax|forms)(?:/|[\'"])#i', $source) === 1) {
                $findings[] = 'Adapter tax/form dependency: ' . $relative;
            }
        }
        return $findings;
    }

    public static function hasForbiddenPhpDomainDependency(string $source): bool
    {
        $applicationNamespace = '/use\s+DichiaroDaMe\\\\(?:Application|Infrastructure|'
            . 'Kernel|Broker|Tax|Forms)\\\\/';
        return preg_match($applicationNamespace, $source) === 1
            || preg_match('/\bPDO\b/', $source) === 1;
    }

    public static function hasForbiddenTypeScriptDomainDependency(string $source): bool
    {
        $import = '#from\s+[\'"](?:@angular/|[^\'"]*/(?:core|features|adapters|tax|forms)(?:/|[\'"]))#i';
        $runtimeIo = '/\b(?:HttpClient|XMLHttpRequest|localStorage|sessionStorage|indexedDB)\b/';
        return preg_match($import, $source) === 1
            || preg_match($runtimeIo, $source) === 1;
    }
}
