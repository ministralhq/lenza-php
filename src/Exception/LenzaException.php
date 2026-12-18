<?php

declare(strict_types=1);

namespace Lenza\Exception;

/**
 * An error answered by the API. The message is in Portuguese, ready to show to a person.
 */
class LenzaException extends \RuntimeException
{
    /**
     * @param array<string, list<string>> $errors
     * @param array<string, string> $headers lower-case names
     */
    public function __construct(
        string $message,
        private readonly int $status = 0,
        private readonly ?string $errorCode = null,
        private readonly array $errors = [],
        private readonly ?string $requestId = null,
        private readonly array $headers = [],
        private readonly mixed $body = null,
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message, $status, $previous);
    }

    /** HTTP status (0 when there was no answer). */
    public function getStatus(): int
    {
        return $this->status;
    }

    /** The API's error code, such as missing_scope or rate_limited. */
    public function getErrorCode(): ?string
    {
        return $this->errorCode;
    }

    /** @return array<string, list<string>> invalid fields (422) */
    public function getErrors(): array
    {
        return $this->errors;
    }

    /** X-Request-Id: send it to support. */
    public function getRequestId(): ?string
    {
        return $this->requestId;
    }

    public function getHeader(string $name): ?string
    {
        return $this->headers[strtolower($name)] ?? null;
    }

    public function getBody(): mixed
    {
        return $this->body;
    }
}
