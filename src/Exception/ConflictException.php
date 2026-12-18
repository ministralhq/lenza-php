<?php

declare(strict_types=1);

namespace Lenza\Exception;

/** 409: the Idempotency-Key was reused with another request, or is still in progress. */
class ConflictException extends LenzaException
{
}
