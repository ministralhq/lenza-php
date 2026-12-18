<?php

declare(strict_types=1);

namespace Lenza;

use Lenza\Exception\AuthenticationException;
use Lenza\Exception\ConflictException;
use Lenza\Exception\ConnectionException;
use Lenza\Exception\LenzaException;
use Lenza\Exception\NotFoundException;
use Lenza\Exception\PermissionException;
use Lenza\Exception\RateLimitException;
use Lenza\Exception\ServerException;
use Lenza\Exception\ValidationException;

/**
 * The HTTP layer: authentication, JSON or multipart bodies, errors, timeouts, retries and idempotency.
 *
 * @internal use Lenza
 */
final class HttpClient
{
    public const DEFAULT_BASE_URL = 'https://api.lenza.com.br/v1';

    public readonly string $baseUrl;
    private readonly string $apiKey;
    private readonly float $timeout;
    private readonly int $maxRetries;
    /** @var array<string, string> */
    private readonly array $headers;
    /** @var callable(string, string, list<string>, string|array<string, mixed>|null, float): array{status: int, headers: array<string, string>, body: string} */
    private $transport;
    /** @var callable(float): void */
    private $sleep;

    /** @param array<string, mixed> $options */
    public function __construct(?string $apiKey, array $options = [])
    {
        $apiKey ??= getenv('LENZA_API_KEY') ?: null;
        if ($apiKey === null || $apiKey === '') {
            throw new LenzaException('Informe a chave da API: new Lenza(\'lz_live_…\') ou a variável de ambiente LENZA_API_KEY.');
        }
        $this->apiKey = $apiKey;
        $this->baseUrl = rtrim((string) ($options['base_url'] ?? self::DEFAULT_BASE_URL), '/');
        $this->timeout = (float) ($options['timeout'] ?? 30);
        $this->maxRetries = (int) ($options['max_retries'] ?? 2);
        $this->headers = $options['headers'] ?? [];
        $this->transport = $options['transport'] ?? [self::class, 'curl'];
        $this->sleep = $options['sleep'] ?? static fn (float $seconds) => usleep((int) ($seconds * 1_000_000));
    }

    /** @param array<string, mixed> $options query, body, idempotency_key, timeout, max_retries, headers, binary (answer the raw bytes) */
    public function request(string $method, string $path, array $options = []): mixed
    {
        $method = strtoupper($method);
        $url = $this->baseUrl . '/' . ltrim($path, '/') . self::queryString($options['query'] ?? []);
        $write = $method !== 'GET' && $method !== 'HEAD';
        $idempotencyKey = $write ? (string) ($options['idempotency_key'] ?? self::uuid()) : null;
        $maxRetries = (int) ($options['max_retries'] ?? $this->maxRetries);
        $timeout = (float) ($options['timeout'] ?? $this->timeout);

        $binary = (bool) ($options['binary'] ?? false);
        $headers = [
            'Accept' => $binary ? 'application/pdf, application/json' : 'application/json',
            'Authorization' => 'Bearer ' . $this->apiKey,
            'User-Agent' => 'lenza-php/' . Lenza::VERSION . ' PHP/' . PHP_VERSION,
        ] + ($options['headers'] ?? []) + $this->headers;
        if ($idempotencyKey !== null) {
            $headers['Idempotency-Key'] = $idempotencyKey;
        }

        $body = null;
        if (isset($options['body'])) {
            if (is_array($options['body']) && self::hasFile($options['body'])) {
                $body = self::flatten($options['body']);
            } else {
                $headers['Content-Type'] = 'application/json';
                $body = json_encode($options['body'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            }
        }
        $lines = [];
        foreach ($headers as $name => $value) {
            $lines[] = $name . ': ' . $value;
        }

        for ($attempt = 0; ; $attempt++) {
            try {
                $response = ($this->transport)($method, $url, $lines, $body, $timeout);
            } catch (ConnectionException $e) {
                if ($attempt < $maxRetries) {
                    ($this->sleep)($this->backoff($attempt));
                    continue;
                }
                throw $e;
            }

            $status = (int) $response['status'];
            $responseHeaders = array_change_key_case($response['headers'] ?? [], CASE_LOWER);
            $text = (string) ($response['body'] ?? '');
            if ($binary && $status >= 200 && $status < 300) {
                return $text;
            }
            $data = $text === '' ? null : json_decode($text, true);
            if ($text !== '' && $data === null && json_last_error() !== JSON_ERROR_NONE) {
                $data = $text;
            }

            if ($status >= 200 && $status < 300) {
                return $data;
            }

            $payload = is_array($data) ? $data : [];
            $code = isset($payload['code']) ? (string) $payload['code'] : null;
            $retryable = $status === 429 || $status >= 500 || $code === 'idempotency_in_progress';
            if ($retryable && $attempt < $maxRetries) {
                $after = $responseHeaders['retry-after'] ?? null;
                ($this->sleep)(is_numeric($after) && (float) $after > 0 ? min((float) $after, 60.0) : $this->backoff($attempt));
                continue;
            }

            throw self::error($status, (string) ($payload['message'] ?? "A API respondeu {$status}."), $code, $payload['errors'] ?? [], $responseHeaders, $data);
        }
    }

    /**
     * Every item of a list, fetching the next page only when it is needed.
     *
     * @param array<string, mixed> $query
     * @param array<string, mixed> $options
     * @return \Generator<int, array<string, mixed>>
     */
    public function paginate(string $path, array $query = [], array $options = []): \Generator
    {
        $page = (int) ($query['page'] ?? 1);
        while (true) {
            $result = Page::fromArray((array) $this->request('GET', $path, ['query' => ['page' => $page] + $query] + $options));
            foreach ($result->data as $item) {
                yield $item;
            }
            if (!$result->hasMore() || $result->data === []) {
                return;
            }
            $page++;
        }
    }

    /** 0.5 s, 1 s, 2 s… up to 8 s, with a little randomness so many clients do not retry in step. */
    private function backoff(int $attempt): float
    {
        return min(8.0, 0.5 * 2 ** $attempt) * (0.8 + mt_rand() / mt_getrandmax() * 0.4);
    }

    /**
     * @param array<string, mixed> $errors
     * @param array<string, string> $headers
     */
    private static function error(int $status, string $message, ?string $code, array $errors, array $headers, mixed $body): LenzaException
    {
        $class = match (true) {
            $status === 401 => AuthenticationException::class,
            $status === 403 => PermissionException::class,
            $status === 404 => NotFoundException::class,
            $status === 409 => ConflictException::class,
            $status === 422 => ValidationException::class,
            $status === 429 => RateLimitException::class,
            $status >= 500 => ServerException::class,
            default => LenzaException::class,
        };

        return new $class($message, $status, $code, $errors, $headers['x-request-id'] ?? null, $headers, $body);
    }

    /** @param array<string, mixed> $query */
    private static function queryString(array $query): string
    {
        $query = array_filter($query, static fn ($v) => $v !== null);
        foreach ($query as $k => $v) {
            if (is_bool($v)) {
                $query[$k] = $v ? '1' : '0';
            }
        }

        return $query === [] ? '' : '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
    }

    private static function hasFile(mixed $value): bool
    {
        if ($value instanceof \CURLFile || $value instanceof \CURLStringFile) {
            return true;
        }
        if (is_array($value)) {
            foreach ($value as $item) {
                if (self::hasFile($item)) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Nested arrays in the bracket notation of multipart forms: signers[0][name]. Booleans become 1 and 0.
     *
     * @param array<string, mixed> $value
     * @return array<string, string|\CURLFile|\CURLStringFile>
     */
    public static function flatten(array $value, string $prefix = ''): array
    {
        $out = [];
        foreach ($value as $key => $item) {
            $name = $prefix === '' ? (string) $key : "{$prefix}[{$key}]";
            if ($item === null) {
                continue;
            }
            if (is_array($item)) {
                $out += self::flatten($item, $name);
            } elseif ($item instanceof \CURLFile || $item instanceof \CURLStringFile) {
                $out[$name] = $item;
            } elseif (is_bool($item)) {
                $out[$name] = $item ? '1' : '0';
            } else {
                $out[$name] = (string) $item;
            }
        }

        return $out;
    }

    private static function uuid(): string
    {
        $b = random_bytes(16);
        $b[6] = chr((ord($b[6]) & 0x0F) | 0x40);
        $b[8] = chr((ord($b[8]) & 0x3F) | 0x80);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($b), 4));
    }

    /**
     * The default transport, with ext-curl.
     *
     * @param list<string> $headers
     * @param string|array<string, mixed>|null $body
     * @return array{status: int, headers: array<string, string>, body: string}
     */
    public static function curl(string $method, string $url, array $headers, string|array|null $body, float $timeout): array
    {
        $handle = curl_init($url);
        $responseHeaders = [];
        curl_setopt_array($handle, [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CONNECTTIMEOUT_MS => (int) min($timeout * 1000, 10_000),
            CURLOPT_TIMEOUT_MS => (int) ($timeout * 1000),
            CURLOPT_HEADERFUNCTION => static function ($curl, string $line) use (&$responseHeaders): int {
                $parts = explode(':', $line, 2);
                if (count($parts) === 2) {
                    $responseHeaders[strtolower(trim($parts[0]))] = trim($parts[1]);
                }

                return strlen($line);
            },
        ]);
        if ($body !== null) {
            curl_setopt($handle, CURLOPT_POSTFIELDS, $body);
        }
        $text = curl_exec($handle);
        if ($text === false) {
            $errno = curl_errno($handle);
            $message = $errno === CURLE_OPERATION_TIMEDOUT
                ? sprintf('A API não respondeu em %s s.', rtrim(rtrim(number_format($timeout, 1, '.', ''), '0'), '.'))
                : 'Não foi possível conectar à API do Lenza: ' . curl_error($handle);
            throw new ConnectionException($message);
        }
        $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);

        return ['status' => $status, 'headers' => $responseHeaders, 'body' => (string) $text];
    }
}
