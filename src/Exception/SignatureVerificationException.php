<?php

declare(strict_types=1);

namespace Lenza\Exception;

/** A webhook delivery whose Lenza-Signature does not check out. */
class SignatureVerificationException extends \RuntimeException
{
}
