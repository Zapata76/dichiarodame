<?php

declare(strict_types=1);

/**
 * Purpose: Verifies package-level SBOM and checksum artifacts after generation.
 * Boundaries:
 * - Reads repository-owned release metadata only and performs no network or signing.
 */

$root = dirname(__DIR__);
$sbomPath = $root . '/artifacts/sbom.spdx.json';
$checksumPath = $root . '/artifacts/SHA256SUMS';
$sbom = json_decode((string) file_get_contents($sbomPath), true);
if (!is_array($sbom) || ($sbom['spdxVersion'] ?? null) !== 'SPDX-2.3') {
    throw new RuntimeException('Invalid SPDX document.');
}
$packages = isset($sbom['packages']) && is_array($sbom['packages'])
    ? $sbom['packages']
    : [];
if (count($packages) < 100) {
    throw new RuntimeException('SBOM is not expanded to locked packages.');
}
$identities = [];
foreach ($packages as $package) {
    if (
        !is_array($package)
        || !isset($package['SPDXID'], $package['name'], $package['versionInfo'])
        || !is_string($package['SPDXID'])
    ) {
        throw new RuntimeException('Incomplete SBOM package.');
    }
    $identities[] = $package['SPDXID'];
}
if (count(array_unique($identities)) !== count($identities)) {
    throw new RuntimeException('Duplicate SPDX package identity.');
}
$lines = file($checksumPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
if (!is_array($lines) || count($lines) < 3) {
    throw new RuntimeException('Checksum manifest is incomplete.');
}
foreach ($lines as $line) {
    if (preg_match('/^([a-f0-9]{64})  (.+)$/', $line, $matches) !== 1) {
        throw new RuntimeException('Invalid checksum line.');
    }
    $path = $root . '/' . str_replace('\\', '/', $matches[2]);
    if (!is_file($path) || !hash_equals($matches[1], (string) hash_file('sha256', $path))) {
        throw new RuntimeException('Checksum mismatch: ' . $matches[2]);
    }
}
fwrite(
    STDOUT,
    sprintf("Release artifact verification: PASS (%d packages, %d checksums)\n", count($packages), count($lines))
);
