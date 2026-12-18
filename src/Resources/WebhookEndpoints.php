<?php

declare(strict_types=1);

namespace Lenza\Resources;

use Lenza\Page;

/** /webhook_endpoints. create() answers the secret (whsec_…) only once. */
final class WebhookEndpoints extends Resource
{
    /**
     * One page: $page->data, $page->meta, $page->hasMore().
     *
     * @param array<string, mixed> $params filters, page, per_page
     * @param array<string, mixed> $options
     */
    public function list(array $params = [], array $options = []): Page
    {
        return $this->page('/webhook_endpoints', $params, $options);
    }

    /**
     * Every item, page after page (a generator).
     *
     * @param array<string, mixed> $params
     * @param array<string, mixed> $options
     * @return \Generator<int, array<string, mixed>>
     */
    public function all(array $params = [], array $options = []): \Generator
    {
        return $this->http->paginate('/webhook_endpoints', $params, $options);
    }

    /**
     * @param array<string, mixed> $params
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    public function create(array $params, array $options = []): array
    {
        return $this->call('POST', '/webhook_endpoints', ['body' => $params] + $options);
    }

    /**
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    public function delete(int $id, array $options = []): array
    {
        return $this->call('DELETE', '/webhook_endpoints/' . self::id($id), $options);
    }
}
