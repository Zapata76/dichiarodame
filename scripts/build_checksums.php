<?php

declare(strict_types=1);

/**
 * Purpose: Produces SHA-256 checksums for reproducibility inputs and build output.
 * Boundaries:
 * - Includes repository artifacts only and no user-selected or exported fiscal files.
 */

$root = dirname(__DIR__);
$candidates = [
    'composer.lock',
    'package-lock.json',
    'artifacts/sbom.spdx.json',
    'artifacts/release-manifest.json',
    'artifacts/dichiarodame-0.1.0-alpha.0.zip',
];
$browserBuild = $root . '/frontend/dist/frontend/browser';
if (is_dir($browserBuild)) {
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(
        $browserBuild,
        RecursiveDirectoryIterator::SKIP_DOTS
    ));
    foreach ($iterator as $item) {
        if ($item->isFile()) {
            $candidates[] = substr($item->getPathname(), strlen($root) + 1);
        }
    }
}
sort($candidates, SORT_STRING);
$lines = [];
foreach ($candidates as $relative) {
    $path = $root . '/' . str_replace('\\', '/', $relative);
    if (is_file($path)) {
        $lines[] = hash_file('sha256', $path) . '  ' . str_replace('\\', '/', $relative);
    }
}
$directory = $root . '/artifacts';
if (!is_dir($directory) && !mkdir($directory, 0775, true) && !is_dir($directory)) {
    fwrite(STDERR, "Unable to create artifacts directory.\n");
    exit(1);
}
file_put_contents($directory . '/SHA256SUMS', implode("\n", $lines) . "\n");
fwrite(STDOUT, "Checksums written to artifacts/SHA256SUMS\n");
