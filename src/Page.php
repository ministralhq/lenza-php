<?php

declare(strict_types=1);

namespace Lenza;

/**
 * One page of a list: $page->data (the items, as associative arrays) and $page->meta (page, per_page, total, has_more).
 *
 * @implements \IteratorAggregate<int, array<string, mixed>>
 */
final class Page implements \IteratorAggregate, \Countable
{
    /**
     * @param list<array<string, mixed>> $data
     * @param array{page?: int, per_page?: int, total?: int, has_more?: bool} $meta
     */
    public function __construct(
        public readonly array $data,
        public readonly array $meta,
    ) {
    }

    /** @param array<string, mixed> $payload */
    public static function fromArray(array $payload): self
    {
        return new self(array_values($payload['data'] ?? []), $payload['meta'] ?? []);
    }

    public function hasMore(): bool
    {
        return (bool) ($this->meta['has_more'] ?? false);
    }

    public function getIterator(): \ArrayIterator
    {
        return new \ArrayIterator($this->data);
    }

    public function count(): int
    {
        return count($this->data);
    }
}
