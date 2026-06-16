<?php

declare(strict_types=1);

namespace IdempotentWebhook\Tests;

use IdempotentWebhook\Exceptions\InvalidSignatureException;
use IdempotentWebhook\SignatureVerifier;
use PHPUnit\Framework\TestCase;

final class SignatureVerifierTest extends TestCase
{
    public function testValidSignaturePasses(): void
    {
        $verifier = new SignatureVerifier('whsec_test');
        $payload = '{"id":"evt_1","type":"payment.succeeded"}';
        $signature = $verifier->sign($payload);

        $this->assertTrue($verifier->isValid($payload, $signature));
    }

    public function testTamperedPayloadFails(): void
    {
        $verifier = new SignatureVerifier('whsec_test');
        $signature = $verifier->sign('{"amount":100}');

        $this->assertFalse($verifier->isValid('{"amount":999}', $signature));
    }

    public function testVerifyThrowsOnMismatch(): void
    {
        $this->expectException(InvalidSignatureException::class);
        (new SignatureVerifier('whsec_test'))->verify('{"a":1}', 'deadbeef');
    }
}
