<?php

declare(strict_types=1);

/**
 * Purpose: Represents the minimal immutable HTTP request used by the local API.
 * Responsibilities:
 * - Normalize method, path, headers, and body at the front-controller boundary.
 * - Keep PHP superglobals out of controllers and domain services.
 * Boundaries:
 * - Must not parse cookies, uploaded files, sessions, or query-string case data.
 */

namespace DichiaroDaMe\Kernel\Http;

final class Request
{
    /** @var string */
    private $method;
    /** @var string */
    private $path;
    /** @var array<string,string> */
    private $headers;
    /** @var string */
    private $body;

    /**
     * @param array<string,string> $headers
     */
    public function __construct(string $method, string $path, array $headers, string $body = '')
    {
        $this->method = strtoupper($method);
        $this->path = $path === '' ? '/' : $path;
        $this->headers = [];
        foreach ($headers as $name => $value) {
            $this->headers[strtolower($name)] = trim($value);
        }
        $this->body = $body;
    }

    public static function fromGlobals(): self
    {
        $method = isset($_SERVER['REQUEST_METHOD']) ? (string) $_SERVER['REQUEST_METHOD'] : 'GET';
        $uri = isset($_SERVER['REQUEST_URI']) ? (string) $_SERVER['REQUEST_URI'] : '/';
        $path = parse_url($uri, PHP_URL_PATH);
        $body = file_get_contents('php://input');

        return new self(
            $method,
            is_string($path) ? $path : '/',
            self::headersFromServer($_SERVER),
            is_string($body) ? $body : ''
        );
    }

    public function method(): string
    {
        return $this->method;
    }

    public function path(): string
    {
        return $this->path;
    }

    public function header(string $name): ?string
    {
        $normalized = strtolower($name);
        return array_key_exists($normalized, $this->headers)
            ? $this->headers[$normalized]
            : null;
    }

    public function body(): string
    {
        return $this->body;
    }

    public function contentLength(): int
    {
        $declared = $this->header('content-length');
        if ($declared !== null && preg_match('/^\d+$/', $declared) === 1) {
            return (int) $declared;
        }
        return strlen($this->body);
    }

    /**
     * @param array<string,mixed> $server
     * @return array<string,string>
     */
    private static function headersFromServer(array $server): array
    {
        $headers = [];
        foreach ($server as $name => $value) {
            if (!is_string($value)) {
                continue;
            }
            if (strpos($name, 'HTTP_') === 0) {
                $headers[str_replace('_', '-', substr($name, 5))] = $value;
            } elseif ($name === 'CONTENT_TYPE' || $name === 'CONTENT_LENGTH') {
                $headers[str_replace('_', '-', $name)] = $value;
            }
        }
        return $headers;
    }
}
