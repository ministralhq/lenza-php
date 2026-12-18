<?php

declare(strict_types=1);

namespace Lenza\Resources;

/** /term_acceptances */
final class TermAcceptances extends Resource
{
    /**
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    public function retrieve(string $id, array $options = []): array
    {
        return $this->call('GET', '/term_acceptances/' . self::id($id), $options);
    }

    /**
     * The receipt, with the hash and the signature to check it independently.
     *
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    public function receipt(string $id, array $options = []): array
    {
        return $this->call('GET', '/term_acceptances/' . self::id($id) . '/receipt', $options);
    }
}
