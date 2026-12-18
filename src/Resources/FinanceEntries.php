<?php

declare(strict_types=1);

namespace Lenza\Resources;

use Lenza\Page;

/** /finance/entries */
final class FinanceEntries extends Resource
{
    /**
     * One page: $page->data, $page->meta, $page->hasMore().
     *
     * @param array<string, mixed> $params filters, page, per_page
     * @param array<string, mixed> $options
     */
    public function list(array $params = [], array $options = []): Page
    {
        return $this->page('/finance/entries', $params, $options);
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
        return $this->http->paginate('/finance/entries', $params, $options);
    }

    /**
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    public function retrieve(int $id, array $options = []): array
    {
        return $this->call('GET', '/finance/entries/' . self::id($id), $options);
    }
}
