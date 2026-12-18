<?php

declare(strict_types=1);

namespace Lenza;

use Lenza\Resources\Clients;
use Lenza\Resources\Contracts;
use Lenza\Resources\Envelopes;
use Lenza\Resources\Events;
use Lenza\Resources\FinanceEntries;
use Lenza\Resources\Quotes;
use Lenza\Resources\TermAcceptances;
use Lenza\Resources\Terms;
use Lenza\Resources\WebhookEndpoints;

/**
 * The Lenza API.
 *
 *     $lenza = new Lenza(getenv('LENZA_API_KEY'));
 *     $page = $lenza->clients->list(['status' => 'active']);
 *
 * Options: base_url, timeout (seconds), max_retries, headers, transport (tests).
 */
final class Lenza
{
    public const VERSION = '1.0.0';

    public readonly Clients $clients;
    public readonly Quotes $quotes;
    public readonly Contracts $contracts;
    public readonly FinanceEntries $financeEntries;
    public readonly Envelopes $envelopes;
    public readonly Terms $terms;
    public readonly TermAcceptances $termAcceptances;
    public readonly Events $events;
    public readonly WebhookEndpoints $webhookEndpoints;
    private readonly HttpClient $http;

    /**
     * @param array{base_url?: string, timeout?: int|float, max_retries?: int, headers?: array<string, string>, transport?: callable} $options
     */
    public function __construct(?string $apiKey = null, array $options = [])
    {
        $this->http = new HttpClient($apiKey, $options);
        $this->clients = new Clients($this->http);
        $this->quotes = new Quotes($this->http);
        $this->contracts = new Contracts($this->http);
        $this->financeEntries = new FinanceEntries($this->http);
        $this->envelopes = new Envelopes($this->http);
        $this->terms = new Terms($this->http);
        $this->termAcceptances = new TermAcceptances($this->http);
        $this->events = new Events($this->http);
        $this->webhookEndpoints = new WebhookEndpoints($this->http);
    }

    /**
     * The key in use: company, person, scopes, test or live, expiry.
     *
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    public function me(array $options = []): array
    {
        return $this->http->request('GET', '/me', $options);
    }

    /**
     * Checks a signed PDF: 'file' => File::fromPath('assinado.pdf') (multipart) or only its 'sha256'. Says whether it
     * is a Lenza document, which copy, who signed and whether the trail and the signatures inside the file are intact.
     *
     * @param array{file?: \CURLFile|\CURLStringFile, sha256?: string} $params
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    public function validate(array $params, array $options = []): array
    {
        return (array) $this->http->request('POST', '/validate', ['body' => $params] + $options);
    }

    /**
     * Any endpoint, also the ones newer than this version of the SDK.
     *
     * @param array{query?: array<string, mixed>, body?: array<string, mixed>, idempotency_key?: string, timeout?: int|float, max_retries?: int, headers?: array<string, string>} $options
     */
    public function request(string $method, string $path, array $options = []): mixed
    {
        return $this->http->request($method, $path, $options);
    }

    /**
     * Every item of any list endpoint.
     *
     * @param array<string, mixed> $query
     * @param array<string, mixed> $options
     * @return \Generator<int, array<string, mixed>>
     */
    public function paginate(string $path, array $query = [], array $options = []): \Generator
    {
        return $this->http->paginate($path, $query, $options);
    }

    public function baseUrl(): string
    {
        return $this->http->baseUrl;
    }
}
