<?php

declare(strict_types=1);

namespace Lenza\Resources;

use Lenza\Page;

/** /quotes */
final class Quotes extends Resource
{
    /**
     * One page: $page->data, $page->meta, $page->hasMore().
     *
     * @param array<string, mixed> $params filters, page, per_page
     * @param array<string, mixed> $options
     */
    public function list(array $params = [], array $options = []): Page
    {
        return $this->page('/quotes', $params, $options);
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
        return $this->http->paginate('/quotes', $params, $options);
    }

    /**
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    public function retrieve(int $id, array $options = []): array
    {
        return $this->call('GET', '/quotes/' . self::id($id), $options);
    }
}
