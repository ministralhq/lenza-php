<?php

declare(strict_types=1);

namespace Lenza\Exception;

/** 422: some fields are invalid; see getErrors() or field(). */
class ValidationException extends LenzaException
{
    /** @return list<string> the messages of one field */
    public function field(string $name): array
    {
        return $this->getErrors()[$name] ?? [];
    }
}
