<?php

declare(strict_types=1);

/**
 * Purpose: Enumerates repository files for deterministic quality checks.
 * Responsibilities:
 * - Walk only explicitly requested repository roots.
 * - Exclude dependencies, VCS metadata, build output, and generated artifacts.
 * Boundaries:
 * - Must not follow symlinks or inspect paths outside the repository.
 */

namespace DichiaroDaMe\Quality;

use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

final class RepositoryFiles
{
    private const EXCLUDED_SEGMENTS = [
        '.git',
        '.build',
        'artifacts',
        'coverage',
        'dist',
        'node_modules',
        'vendor',
    ];

    /** @var string */
    private $root;

    public function __construct(string $root)
    {
        $resolved = realpath($root);
        if ($resolved === false) {
            throw new \InvalidArgumentException('Repository root does not exist.');
        }
        $this->root = rtrim($resolved, DIRECTORY_SEPARATOR);
    }

    /**
     * @param list<string> $roots
     * @param list<string> $extensions
     * @return list<string>
     */
    public function collect(array $roots, array $extensions = []): array
    {
        $paths = [];
        foreach ($roots as $relativeRoot) {
            $candidate = $this->root . DIRECTORY_SEPARATOR . $relativeRoot;
            if (is_file($candidate)) {
                $paths[] = $candidate;
                continue;
            }
            if (!is_dir($candidate)) {
                continue;
            }
            $paths = array_merge($paths, $this->walk($candidate, $extensions));
        }
        sort($paths, SORT_STRING);
        return array_values(array_unique($paths));
    }

    public function relative(string $path): string
    {
        return str_replace(
            DIRECTORY_SEPARATOR,
            '/',
            ltrim(substr($path, strlen($this->root)), DIRECTORY_SEPARATOR)
        );
    }

    /**
     * @param list<string> $extensions
     * @return list<string>
     */
    private function walk(string $directory, array $extensions): array
    {
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($directory, RecursiveDirectoryIterator::SKIP_DOTS)
        );
        $paths = [];
        /** @var SplFileInfo $item */
        foreach ($iterator as $item) {
            $path = $item->getPathname();
            if (!$item->isFile() || $this->isExcluded($path)) {
                continue;
            }
            $extension = strtolower((string) pathinfo($path, PATHINFO_EXTENSION));
            if ($extensions === [] || in_array($extension, $extensions, true)) {
                $paths[] = $path;
            }
        }
        return $paths;
    }

    private function isExcluded(string $path): bool
    {
        $normalized = '/' . str_replace('\\', '/', $path) . '/';
        foreach (self::EXCLUDED_SEGMENTS as $segment) {
            if (strpos($normalized, '/' . $segment . '/') !== false) {
                return true;
            }
        }
        return is_link($path);
    }
}
