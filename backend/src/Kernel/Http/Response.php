<?php

declare(strict_types=1);

/**
 * Purpose: Represents and emits an immutable local API response.
 * Responsibilities:
 * - Serialize JSON without leaking stack traces or request payloads.
 * - Keep response headers explicit and testable.
 * Boundaries:
 * - Must not create cookies, sessions, cache entries, or temporary files.
 */

namespace DichiaroDaMe\Kernel\Http;

final class Response
{
    /** @var int */
    private $status;
    /** @var array<string,string> */
    private $headers;
    /** @var string */
    private $body;

    /**
     * @param array<string,string> $headers
     */
    public function __construct(int $status, array $headers, string $body)
    {
        $this->status = $status;
        $this->headers = $headers;
        $this->body = $body;
    }

    /**
     * @param array<string,mixed> $payload
     */
    public static function json(array $payload, int $status = 200): self
    {
        $body = json_encode(
            $payload,
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR
        );
        return new self($status, ['Content-Type' => 'application/json; charset=utf-8'], $body);
    }

    public function withHeader(string $name, string $value): self
    {
        $copy = clone $this;
        $copy->headers[$name] = $value;
        return $copy;
    }

    public function status(): int
    {
        return $this->status;
    }

    /**
     * @return array<string,string>
     */
    public function headers(): array
    {
        return $this->headers;
    }

    public function body(): string
    {
        return $this->body;
    }

    public function send(): void
    {
        http_response_code($this->status);
        foreach ($this->headers as $name => $value) {
            header($name . ': ' . $value, true);
        }
        echo $this->body;
    }
}
