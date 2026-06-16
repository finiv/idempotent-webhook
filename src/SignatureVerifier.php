<?php

declare(strict_types=1);

namespace IdempotentWebhook;

use IdempotentWebhook\Exceptions\InvalidSignatureException;

/**
 * HMAC-SHA256 signature verification (Stripe / GitHub style).
 *
 * Always compares with hash_equals() to avoid timing attacks — never `===`.
 */
final class SignatureVerifier
{
    public function __construct(
        private readonly string $secret,
        private readonly string $algo = 'sha256',
    ) {
    }

    public function sign(string $payload): string
    {
        return hash_hmac($this->algo, $payload, $this->secret);
    }

    public function isValid(string $payload, string $signature): bool
    {
        return hash_equals($this->sign($payload), $signature);
    }

    /** @throws InvalidSignatureException */
    public function verify(string $payload, string $signature): void
    {
        if (!$this->isValid($payload, $signature)) {
            throw new InvalidSignatureException('Webhook signature verification failed');
        }
    }
}
