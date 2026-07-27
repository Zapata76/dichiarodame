<?php

declare(strict_types=1);

/**
 * Purpose: Captures a public-reference URL and returns a deterministic synthetic JSON body.
 * Boundaries:
 * - Test double only; performs no network request or fiscal-data processing.
 */

namespace DichiaroDaMe\Tests\Support;

use DichiaroDaMe\Infrastructure\ReferenceData\PublicJsonClient;

final class FakePublicJsonClient implements PublicJsonClient
{
    /** @var string */
    public $url = '';
    /** @var string */
    private $body;

    public function __construct(string $body)
    {
        $this->body = $body;
    }

    public function get(string $url): string
    {
        $this->url = $url;
        return $this->body;
    }
}
