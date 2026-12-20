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

    /**
     * Creates the proposal as a draft. Items from the catalog ('service_id') or free ('name' + 'unit_price_cents');
     * money in cents.
     *
     * @param array<string, mixed> $params
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    public function create(array $params, array $options = []): array
    {
        return $this->call('POST', '/quotes', ['body' => $params] + $options);
    }

    /**
     * Only the fields you send change; 'items' replaces the whole list.
     *
     * @param array<string, mixed> $params
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    public function update(int $id, array $params, array $options = []): array
    {
        return $this->call('PATCH', '/quotes/' . self::id($id), ['body' => $params] + $options);
    }

    /**
     * Moves the proposal to the panel's trash.
     *
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    public function delete(int $id, array $options = []): array
    {
        return $this->call('DELETE', '/quotes/' . self::id($id), $options);
    }

    /**
     * "Criar a partir desta": a new draft with the items, values and conditions of the original, with its own number.
     * Optional 'client_id', 'title' and 'validity' change the copy.
     *
     * @param array{client_id?: int|null, title?: string, validity?: string|null} $params
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    public function duplicate(int $id, array $params = [], array $options = []): array
    {
        return $this->call('POST', '/quotes/' . self::id($id) . '/duplicate', ['body' => (object) $params] + $options);
    }

    /**
     * E-mails the proposal to the client (PDF and link to approve) and marks it as sent. With 'to', a test send to
     * that address; the proposal stays as it is.
     *
     * @param array{to?: string} $params
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    public function send(int $id, array $params = [], array $options = []): array
    {
        return $this->call('POST', '/quotes/' . self::id($id) . '/send', ['body' => (object) $params] + $options);
    }

    /**
     * The public link the client opens to read, approve or refuse.
     *
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    public function link(int $id, array $options = []): array
    {
        return $this->call('POST', '/quotes/' . self::id($id) . '/link', $options);
    }
}
