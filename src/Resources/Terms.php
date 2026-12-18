<?php

declare(strict_types=1);

namespace Lenza\Resources;

use Lenza\Page;

/** /terms: clickwrap terms (terms of use, privacy policy) with versions and acceptances. */
final class Terms extends Resource
{
    /**
     * @param array<string, mixed> $params active, updated_since, page, per_page
     * @param array<string, mixed> $options
     */
    public function list(array $params = [], array $options = []): Page
    {
        return $this->page('/terms', $params, $options);
    }

    /**
     * @param array<string, mixed> $params
     * @param array<string, mixed> $options
     * @return \Generator<int, array<string, mixed>>
     */
    public function all(array $params = [], array $options = []): \Generator
    {
        return $this->http->paginate('/terms', $params, $options);
    }

    /**
     * Creates the term with its version 1: 'content' (text) or 'file' (File::fromPath('termos.pdf')).
     *
     * @param array<string, mixed> $params
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    public function create(array $params, array $options = []): array
    {
        return $this->call('POST', '/terms', ['body' => $params] + $options);
    }

    /**
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    public function retrieve(string $id, array $options = []): array
    {
        return $this->call('GET', '/terms/' . self::id($id), $options);
    }

    /**
     * Renames or pauses ('active' => false). The text changes only through publishVersion().
     *
     * @param array<string, mixed> $params
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    public function update(string $id, array $params, array $options = []): array
    {
        return $this->call('PATCH', '/terms/' . self::id($id), ['body' => $params] + $options);
    }

    /**
     * Publishes a new version; published versions never change.
     *
     * @param array<string, mixed> $params content or file, notes
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    public function publishVersion(string $id, array $params, array $options = []): array
    {
        return $this->call('POST', '/terms/' . self::id($id) . '/versions', ['body' => $params] + $options);
    }

    /**
     * @param array<string, mixed> $params email, external_id, document, version, accepted_since, updated_since, page, per_page
     * @param array<string, mixed> $options
     */
    public function listAcceptances(string $id, array $params = [], array $options = []): Page
    {
        return $this->page('/terms/' . self::id($id) . '/acceptances', $params, $options);
    }

    /**
     * @param array<string, mixed> $params
     * @param array<string, mixed> $options
     * @return \Generator<int, array<string, mixed>>
     */
    public function allAcceptances(string $id, array $params = [], array $options = []): \Generator
    {
        return $this->http->paginate('/terms/' . self::id($id) . '/acceptances', $params, $options);
    }

    /**
     * Records an acceptance made in your system: send the person's IP and browser, not your server's.
     *
     * @param array<string, mixed> $params
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    public function accept(string $id, array $params, array $options = []): array
    {
        return $this->call('POST', '/terms/' . self::id($id) . '/acceptances', ['body' => $params] + $options);
    }
}
