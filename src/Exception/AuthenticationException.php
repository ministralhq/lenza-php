<?php

declare(strict_types=1);

namespace Lenza\Exception;

/** 401: the key is missing, wrong, revoked or expired. */
class AuthenticationException extends LenzaException
{
}
