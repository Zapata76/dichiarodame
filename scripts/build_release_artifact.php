<?php

declare(strict_types=1);

// phpcs:disable PSR1.Files.SideEffects

/**
 * Purpose: Builds a source release archive and machine-readable integrity/signing manifest.
 * Boundaries:
 * - Archives committed repository files only and never includes ignored user or build data.
 */

$root = dirname(__DIR__);
$status = [];
$statusCode = 0;
exec('git -C ' . escapeshellarg($root) . ' status --porcelain', $status, $statusCode);
if ($statusCode !== 0 || $status !== []) {
    throw new RuntimeException('Release artifact requires a committed clean worktree.');
}
$commit = commandValue('git -C ' . escapeshellarg($root) . ' rev-parse HEAD');
$directory = $root . '/artifacts';
if (!is_dir($directory) && !mkdir($directory, 0775, true) && !is_dir($directory)) {
    throw new RuntimeException('Unable to create artifacts directory.');
}
$archiveName = 'dichiarodame-0.1.0-alpha.0.zip';
$archive = $directory . '/' . $archiveName;
$output = [];
$exitCode = 0;
exec(
    'git -C ' . escapeshellarg($root)
    . ' archive --format=zip --output=' . escapeshellarg($archive)
    . ' HEAD',
    $output,
    $exitCode
);
if ($exitCode !== 0 || !is_file($archive)) {
    throw new RuntimeException('Unable to build Git source archive.');
}
$manifest = [
    'schemaVersion' => '1.0.0',
    'name' => 'dichiarodame',
    'version' => '0.1.0-alpha.0',
    'revision' => $commit,
    'artifact' => [
        'filename' => $archiveName,
        'sha256' => hash_file('sha256', $archive),
    ],
    'inputs' => [
        'composerLockSha256' => hash_file('sha256', $root . '/composer.lock'),
        'packageLockSha256' => hash_file('sha256', $root . '/package-lock.json'),
    ],
    'signing' => [
        'status' => 'UNSIGNED',
        'reason' => 'No maintainer release-signing key is configured in the local alpha environment.',
    ],
];
$json = json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
if (
    !is_string($json)
    || file_put_contents($directory . '/release-manifest.json', $json . "\n") === false
) {
    throw new RuntimeException('Unable to write release manifest.');
}
fwrite(STDOUT, "Source release artifact and manifest written for revision {$commit}\n");

function commandValue(string $command): string
{
    $output = [];
    $exitCode = 0;
    exec($command, $output, $exitCode);
    if ($exitCode !== 0 || !isset($output[0]) || $output[0] === '') {
        throw new RuntimeException('Release metadata command failed.');
    }
    return trim($output[0]);
}
