<?php

declare(strict_types=1);

/**
 * Purpose: Implements source-level policy checks without external services.
 * Responsibilities:
 * - Detect hard file/function limits, missing purpose headers, and unsafe patterns.
 * - Provide pure string checks that can be exercised with sentinel tests.
 * Boundaries:
 * - Must not rewrite source or suppress a finding based on user data.
 */

namespace DichiaroDaMe\Quality;

final class SourcePolicy
{
    public static function hardFileLimit(string $relativePath): int
    {
        if (preg_match('/(?:Test|\.spec)\.(?:php|ts)$/', $relativePath) === 1) {
            return 500;
        }
        if (preg_match('/Controller\.php$/', $relativePath) === 1) {
            return 180;
        }
        if (preg_match('/(?:Model|Dto|Value|Event)\.php$/', $relativePath) === 1) {
            return 220;
        }
        if (preg_match('/\.(?:ts|mjs)$/', $relativePath) === 1) {
            return 320;
        }
        if (preg_match('/\.php$/', $relativePath) === 1) {
            return 360;
        }
        if (preg_match('/\.html$/', $relativePath) === 1) {
            return 260;
        }
        return 500;
    }

    public static function lineCount(string $source): int
    {
        if ($source === '') {
            return 0;
        }
        return substr_count(str_replace("\r\n", "\n", $source), "\n") + 1;
    }

    /**
     * @return list<array{name:string,lines:int}>
     */
    public static function phpFunctionLengths(string $source): array
    {
        $tokens = token_get_all($source);
        $functions = [];
        $pendingName = null;
        $startLine = null;
        $depth = 0;
        $functionDepth = null;
        $currentLine = 1;
        foreach ($tokens as $token) {
            $tokenLine = is_array($token) ? $token[2] : $currentLine;
            if (is_array($token) && $token[0] === T_FUNCTION) {
                $pendingName = '{closure}';
                $startLine = $token[2];
            }
            if (
                is_array($token)
                && $startLine !== null
                && $pendingName === '{closure}'
                && $token[0] === T_STRING
            ) {
                $pendingName = $token[1];
            }
            $text = is_array($token) ? $token[1] : $token;
            if ($text === '{') {
                $depth++;
                if ($startLine !== null && $functionDepth === null) {
                    $functionDepth = $depth;
                }
            } elseif ($text === '}') {
                if ($functionDepth !== null && $depth === $functionDepth) {
                    $functions[] = [
                        'name' => (string) $pendingName,
                        'lines' => max(1, $tokenLine - (int) $startLine + 1),
                    ];
                    $pendingName = null;
                    $startLine = null;
                    $functionDepth = null;
                }
                $depth--;
            }
            $currentLine = $tokenLine + substr_count($text, "\n");
        }
        return $functions;
    }

    public static function hasPurposeHeader(string $source, string $extension): bool
    {
        $head = substr($source, 0, 900);
        if ($extension === 'php') {
            return strpos($head, 'Purpose:') !== false && strpos($head, 'declare(strict_types=1);') !== false;
        }
        return strpos($head, 'Purpose:') !== false;
    }

    /**
     * @param array<string,string> $patterns
     * @return list<string>
     */
    public static function matchingPatterns(string $source, array $patterns): array
    {
        $matches = [];
        foreach ($patterns as $name => $pattern) {
            if (preg_match($pattern, $source) === 1) {
                $matches[] = $name;
            }
        }
        return $matches;
    }

    /**
     * @return list<string>
     */
    public static function piiKinds(string $source): array
    {
        return self::matchingPatterns($source, [
            'email address' => '/\b[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}\b/i',
            'Italian fiscal code' => '/\b[A-Z]{6}[0-9]{2}[A-Z][0-9]{2}[A-Z][0-9]{3}[A-Z]\b/i',
            'IBKR account identifier' => '/\bU[0-9]{6,10}\b/',
            'IPv4 address' => '/\b(?!(?:127\.0\.0\.1|0\.0\.0\.0)\b)(?:[0-9]{1,3}\.){3}[0-9]{1,3}\b/',
        ]);
    }
}
