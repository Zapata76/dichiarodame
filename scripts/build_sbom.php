<?php

declare(strict_types=1);

// phpcs:disable PSR1.Files.SideEffects

/**
 * Purpose: Generates a deterministic package-level SPDX 2.3 dependency manifest.
 * Responsibilities:
 * - Expand every locked Composer and npm package with version, license, PURL, and root relationship.
 * - Derive document identity and timestamp from reviewed repository inputs.
 * Boundaries:
 * - Performs no network request and records no local path, username, or user data.
 */

$root = dirname(__DIR__);
$composerLock = loadJson($root . '/composer.lock');
$npmLock = loadJson($root . '/package-lock.json');
$packages = array_merge(
    [rootPackage()],
    composerPackages($composerLock),
    npmPackages($npmLock)
);
$uniquePackages = [];
foreach ($packages as $package) {
    $uniquePackages[(string) $package['SPDXID']] = $package;
}
$packages = array_values($uniquePackages);
usort($packages, static function (array $left, array $right): int {
    return strcmp((string) $left['SPDXID'], (string) $right['SPDXID']);
});
$relationships = [];
foreach ($packages as $package) {
    if ($package['SPDXID'] !== 'SPDXRef-Package-Root') {
        $relationships[] = [
            'spdxElementId' => 'SPDXRef-Package-Root',
            'relationshipType' => 'DEPENDS_ON',
            'relatedSpdxElement' => $package['SPDXID'],
        ];
    }
}
$lockHash = hash(
    'sha256',
    hash_file('sha256', $root . '/composer.lock')
    . hash_file('sha256', $root . '/package-lock.json')
);
$document = [
    'spdxVersion' => 'SPDX-2.3',
    'dataLicense' => 'CC0-1.0',
    'SPDXID' => 'SPDXRef-DOCUMENT',
    'name' => 'dichiarodame-community-local-0.1.0-alpha.0',
    'documentNamespace' => 'https://dichiarodame.invalid/sbom/' . $lockHash,
    'creationInfo' => [
        'creators' => ['Tool: scripts/build_sbom.php'],
        'created' => repositoryTimestamp($root),
    ],
    'documentDescribes' => ['SPDXRef-Package-Root'],
    'packages' => $packages,
    'relationships' => $relationships,
];
writeJson($root . '/artifacts/sbom.spdx.json', $document);
fwrite(
    STDOUT,
    sprintf("Package-level SBOM written: %d packages\n", count($packages))
);

/** @return array<string,mixed> */
function loadJson(string $path): array
{
    $decoded = json_decode((string) file_get_contents($path), true);
    if (!is_array($decoded)) {
        throw new RuntimeException('Invalid lockfile: ' . basename($path));
    }
    return $decoded;
}

/** @return array<string,mixed> */
function rootPackage(): array
{
    return [
        'name' => 'dichiarodame',
        'SPDXID' => 'SPDXRef-Package-Root',
        'versionInfo' => '0.1.0-alpha.0',
        'downloadLocation' => 'NOASSERTION',
        'licenseConcluded' => 'AGPL-3.0-only',
        'licenseDeclared' => 'AGPL-3.0-only',
        'filesAnalyzed' => false,
    ];
}

/**
 * @param array<string,mixed> $lock
 * @return list<array<string,mixed>>
 */
function composerPackages(array $lock): array
{
    $result = [];
    foreach (['packages', 'packages-dev'] as $group) {
        $items = isset($lock[$group]) && is_array($lock[$group]) ? $lock[$group] : [];
        foreach ($items as $item) {
            if (!is_array($item) || !isset($item['name'], $item['version'])) {
                continue;
            }
            $licenses = isset($item['license']) && is_array($item['license'])
                ? array_values(array_filter($item['license'], 'is_string'))
                : [];
            $result[] = lockedPackage(
                'composer',
                (string) $item['name'],
                (string) $item['version'],
                licenseExpression($licenses)
            );
        }
    }
    return $result;
}

/**
 * @param array<string,mixed> $lock
 * @return list<array<string,mixed>>
 */
function npmPackages(array $lock): array
{
    $result = [];
    $items = isset($lock['packages']) && is_array($lock['packages'])
        ? $lock['packages']
        : [];
    foreach ($items as $path => $item) {
        if ($path === '' || !is_array($item) || !isset($item['version'])) {
            continue;
        }
        $name = isset($item['name']) && is_string($item['name'])
            ? $item['name']
            : npmNameFromPath((string) $path);
        if ($name === '') {
            continue;
        }
        $license = isset($item['license']) && is_string($item['license'])
            ? $item['license']
            : 'NOASSERTION';
        $result[] = lockedPackage('npm', $name, (string) $item['version'], $license);
    }
    return $result;
}

/** @return array<string,mixed> */
function lockedPackage(
    string $ecosystem,
    string $name,
    string $version,
    string $license
): array {
    $identity = $ecosystem . ':' . $name . '@' . $version;
    return [
        'name' => $name,
        'SPDXID' => 'SPDXRef-Package-' . substr(hash('sha256', $identity), 0, 24),
        'versionInfo' => $version,
        'downloadLocation' => 'NOASSERTION',
        'licenseConcluded' => 'NOASSERTION',
        'licenseDeclared' => $license,
        'filesAnalyzed' => false,
        'externalRefs' => [[
            'referenceCategory' => 'PACKAGE-MANAGER',
            'referenceType' => 'purl',
            'referenceLocator' => sprintf(
                'pkg:%s/%s@%s',
                $ecosystem,
                str_replace('%2F', '/', rawurlencode($name)),
                rawurlencode($version)
            ),
        ]],
    ];
}

function npmNameFromPath(string $path): string
{
    if (preg_match('#(?:^|/)node_modules/((?:@[^/]+/)?[^/]+)$#', $path, $matches) === 1) {
        return $matches[1];
    }
    return $path === 'frontend' ? '@dichiarodame/frontend' : '';
}

/** @param list<string> $licenses */
function licenseExpression(array $licenses): string
{
    if ($licenses === []) {
        return 'NOASSERTION';
    }
    return count($licenses) === 1
        ? $licenses[0]
        : '(' . implode(' OR ', $licenses) . ')';
}

function repositoryTimestamp(string $root): string
{
    $output = [];
    $exitCode = 0;
    exec(
        'git -C ' . escapeshellarg($root) . ' show -s --format=%ct HEAD 2>&1',
        $output,
        $exitCode
    );
    $timestamp = $exitCode === 0 && isset($output[0]) ? (int) $output[0] : 0;
    return gmdate('Y-m-d\TH:i:s\Z', max(0, $timestamp));
}

/** @param array<string,mixed> $document */
function writeJson(string $path, array $document): void
{
    $directory = dirname($path);
    if (!is_dir($directory) && !mkdir($directory, 0775, true) && !is_dir($directory)) {
        throw new RuntimeException('Unable to create artifacts directory.');
    }
    $json = json_encode($document, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    if (!is_string($json) || file_put_contents($path, $json . "\n") === false) {
        throw new RuntimeException('Unable to write SBOM.');
    }
}
