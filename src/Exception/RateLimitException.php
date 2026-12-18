<?php

declare(strict_types=1);

namespace Lenza\Exception;

/** 429: too many requests. */
class RateLimitException extends LenzaException
{
    /** Seconds to wait, from Retry-After. */
    public function getRetryAfter(): ?float
    {
        $value = $this->getHeader('retry-after');

        return is_numeric($value) ? (float) $value : null;
    }
}
