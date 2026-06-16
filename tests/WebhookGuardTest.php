<?php

declare(strict_types=1);

namespace IdempotentWebhook\Tests;

use IdempotentWebhook\PdoIdempotencyStore;
use IdempotentWebhook\WebhookGuard;
use PDO;
use PHPUnit\Framework\TestCase;

final class WebhookGuardTest extends TestCase
{
    private WebhookGuard $guard;

    protected function setUp(): void
    {
        $pdo = new PDO('sqlite::memory:');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $store = new PdoIdempotencyStore($pdo);
        $store->migrate();
        $this->guard = new WebhookGuard($store);
    }

    public function testFirstDeliveryRunsHandler(): void
    {
        $calls = 0;
        $result = $this->guard->handle('evt_1', function () use (&$calls) {
            $calls++;

            return [200, '{"ok":true}'];
        });

        $this->assertSame(1, $calls);
        $this->assertSame(200, $result['status']);
        $this->assertFalse($result['replayed']);
    }

    public function testDuplicateDeliveryDoesNotRunHandlerAgain(): void
    {
        $calls = 0;
        $handler = function () use (&$calls) {
            $calls++;

            return [201, '{"created":true}'];
        };

        $first = $this->guard->handle('evt_2', $handler);
        $second = $this->guard->handle('evt_2', $handler);

        $this->assertSame(1, $calls, 'handler must run exactly once for the same event id');
        $this->assertFalse($first['replayed']);
        $this->assertTrue($second['replayed']);
        $this->assertSame($first['body'], $second['body']);
        $this->assertSame(201, $second['status']);
    }

    public function testDistinctEventsBothRun(): void
    {
        $calls = 0;
        $handler = function () use (&$calls) {
            $calls++;

            return [200, 'ok'];
        };

        $this->guard->handle('evt_a', $handler);
        $this->guard->handle('evt_b', $handler);

        $this->assertSame(2, $calls);
    }
}
