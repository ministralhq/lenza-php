<?php

declare(strict_types=1);

namespace Lenza\Resources;

use Lenza\HttpClient;
use Lenza\Page;

/**
 * Base of the resources. The last argument of every method takes per-call options: idempotency_key, timeout,
 * max_retries, headers.
 */
abstract class Resource
{
    public function __construct(protected readonly HttpClient $http)
    {
    }

    /**
     * @param array<string, mixed> $query
     * @param array<string, mixed> $options
     */
    protected function page(string $path, array $query, array $options): Page
    {
        return Page::fromArray((array) $this->http->request('GET', $path, ['query' => $query] + $options));
    }

    /**
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    protected function call(string $method, string $path, array $options = []): array
    {
        return (array) $this->http->request($method, $path, $options);
    }

    protected static function id(string|int $id): string
    {
        return rawurlencode((string) $id);
    }
}
