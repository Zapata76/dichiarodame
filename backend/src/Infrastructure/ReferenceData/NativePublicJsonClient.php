<?php

declare(strict_types=1);

/**
 * Purpose: Fetches HTTPS JSON only from the official Banca d'Italia rate host.
 * Boundaries:
 * - Fixed allowlist, short timeout, no redirects, credentials, request body, or logging.
 */

namespace DichiaroDaMe\Infrastructure\ReferenceData;

use RuntimeException;

final class NativePublicJsonClient implements PublicJsonClient
{
    public function get(string $url): string
    {
        $parts = parse_url($url);
        if (
            !is_array($parts)
            || ($parts['scheme'] ?? '') !== 'https'
            || ($parts['host'] ?? '') !== 'tassidicambio.bancaditalia.it'
        ) {
            throw new RuntimeException('Public reference URL is not allowlisted.');
        }
        $context = stream_context_create(['http' => [
            'method' => 'GET',
            'header' => "Accept: application/json\r\n",
            'timeout' => 20,
            'follow_location' => 0,
            'ignore_errors' => false,
        ]]);
        $body = file_get_contents($url, false, $context);
        if (!is_string($body) || $body === '' || strlen($body) > 5242880) {
            throw new RuntimeException('Official public reference fetch failed.');
        }
        return $body;
    }
}
