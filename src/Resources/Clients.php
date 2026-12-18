<?php

declare(strict_types=1);

namespace Lenza\Resources;

use Lenza\Page;

/** /clients */
final class Clients extends Resource
{
    /**
     * One page: $page->data, $page->meta, $page->hasMore().
     *
     * @param array<string, mixed> $params filters, page, per_page
     * @param array<string, mixed> $options
     */
    public function list(array $params = [], array $options = []): Page
    {
        return $this->page('/clients', $params, $options);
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
        return $this->http->paginate('/clients', $params, $options);
    }

    /**
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    public function retrieve(int $id, array $options = []): array
    {
        return $this->call('GET', '/clients/' . self::id($id), $options);
    }

    /**
     * @param array<string, mixed> $params
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    public function create(array $params, array $options = []): array
    {
        return $this->call('POST', '/clients', ['body' => $params] + $options);
    }

    /**
     * Only the fields you send change.
     *
     * @param array<string, mixed> $params
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    public function update(int $id, array $params, array $options = []): array
    {
        return $this->call('PATCH', '/clients/' . self::id($id), ['body' => $params] + $options);
    }
}
