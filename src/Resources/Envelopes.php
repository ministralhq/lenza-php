<?php

declare(strict_types=1);

namespace Lenza\Resources;

use Lenza\Page;

/** /envelopes: documents sent for electronic signature. */
final class Envelopes extends Resource
{
    /**
     * One page: $page->data, $page->meta, $page->hasMore().
     *
     * @param array<string, mixed> $params filters, page, per_page
     * @param array<string, mixed> $options
     */
    public function list(array $params = [], array $options = []): Page
    {
        return $this->page('/envelopes', $params, $options);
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
        return $this->http->paginate('/envelopes', $params, $options);
    }

    /**
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    public function retrieve(string $id, array $options = []): array
    {
        return $this->call('GET', '/envelopes/' . self::id($id), $options);
    }

    /**
     * Sent as multipart/form-data: 'file' => File::fromPath('contrato.pdf').
     *
     * @param array<string, mixed> $params
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    public function create(array $params, array $options = []): array
    {
        return $this->call('POST', '/envelopes', ['body' => $params] + $options);
    }

    /**
     * A link to the PDF that lasts 10 minutes: the signed one once ready, the original until then.
     *
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    public function download(string $id, array $options = []): array
    {
        return $this->call('GET', '/envelopes/' . self::id($id) . '/download', $options);
    }

    /**
     * Sends a draft.
     *
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    public function send(string $id, array $options = []): array
    {
        return $this->call('POST', '/envelopes/' . self::id($id) . '/send', $options);
    }

    /**
     * Reminds whoever has not signed yet; 'channel' and 'signer_id' narrow it to one channel or one person.
     *
     * @param array{channel?: string, signer_id?: int} $params
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    public function remind(string $id, array $params = [], array $options = []): array
    {
        return $this->call('POST', '/envelopes/' . self::id($id) . '/remind', ['body' => (object) $params] + $options);
    }

    /**
     * @param array{reason: string} $params
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    public function cancel(string $id, array $params, array $options = []): array
    {
        return $this->call('POST', '/envelopes/' . self::id($id) . '/cancel', ['body' => $params] + $options);
    }

    /**
     * The channels the account can use now (email, whatsapp, sms) and the WhatsApp and SMS messages of the month.
     *
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    public function channels(array $options = []): array
    {
        return $this->call('GET', '/envelopes/channels', $options);
    }

    /**
     * A 10-minute link to a file a signer sent (signers[].attachments).
     *
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    public function downloadAttachment(string $id, int $signerId, int $attachmentId, array $options = []): array
    {
        return $this->call('GET', '/envelopes/' . self::id($id) . '/signers/' . $signerId . '/attachments/' . $attachmentId . '/download', $options);
    }

    /**
     * A single-use link that opens this person's signing page inside an iframe of your site. Ask for a new one every
     * time the page loads, from your server.
     *
     * @param array{expires_in?: int} $params
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    public function embedUrl(string $id, int $signerId, array $params = [], array $options = []): array
    {
        return $this->call('POST', '/envelopes/' . self::id($id) . '/signers/' . $signerId . '/embed_url', ['body' => (object) $params] + $options);
    }

    /**
     * The full audit trail, with the hash chain and the platform's signature.
     *
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    public function auditTrail(string $id, array $options = []): array
    {
        return $this->call('GET', '/envelopes/' . self::id($id) . '/audit_trail', $options);
    }

    /**
     * The signature certificate (the manifest) as a PDF, apart from the document: the bytes of the file.
     *
     * @param array<string, mixed> $options
     */
    public function certificate(string $id, array $options = []): string
    {
        return (string) $this->http->request('GET', '/envelopes/' . self::id($id) . '/certificate', ['binary' => true] + $options);
    }

    /**
     * A 10-minute link to the ICP-Brasil copy, when someone signed with an ICP-Brasil certificate.
     *
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    public function icpFile(string $id, array $options = []): array
    {
        return $this->call('GET', '/envelopes/' . self::id($id) . '/icp_file', $options);
    }

    /**
     * The charge attached to the document (deposit at signing).
     *
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    public function retrievePayment(string $id, array $options = []): array
    {
        return $this->call('GET', '/envelopes/' . self::id($id) . '/payment', $options);
    }

    /**
     * Attaches or changes the charge: amount_cents, description, methods (pix, boleto, card) and timing (before, after).
     *
     * @param array<string, mixed> $params
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    public function setPayment(string $id, array $params, array $options = []): array
    {
        return $this->call('PUT', '/envelopes/' . self::id($id) . '/payment', ['body' => $params] + $options);
    }

    /**
     * Removes the charge, before it is issued.
     *
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    public function removePayment(string $id, array $options = []): array
    {
        return $this->call('DELETE', '/envelopes/' . self::id($id) . '/payment', $options);
    }
}
