<?php

declare(strict_types=1);

namespace IdempotentWebhook\Exceptions;

use RuntimeException;

final class InvalidSignatureException extends RuntimeException
{
}
