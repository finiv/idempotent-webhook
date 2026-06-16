# Idempotent Webhook

Make webhook handlers safe to run N times. Idempotency + signature verification for PHP — framework-agnostic core, with a drop-in Laravel middleware.

Payment providers, payment gateways and most webhook senders **retry on any non-2xx or timeout**. If your handler isn't idempotent, a single dropped `200` means the order is fulfilled twice, the email is sent twice, the account is credited twice. "Check if it already exists" doesn't fix it — two concurrent retries both pass the check.

This library fixes it the only place that's actually atomic: a **unique constraint** on the event id.

```
delivery 1 ─┐
delivery 2 ─┼─> claim(event_id)  ──(unique constraint)──>  exactly one winner
retry   ────┘        winner runs the handler once; everyone else gets the stored response
```

> Software only — no financial logic, no funds, no advice. This is infrastructure.

## Install

```bash
composer require sviatoslav-finiv/idempotent-webhook
```

## Framework-agnostic core

```php
use IdempotentWebhook\{WebhookGuard, PdoIdempotencyStore};

$guard = new WebhookGuard(new PdoIdempotencyStore($pdo));

$result = $guard->handle($eventId, function (): array {
    // ... your side effects: fulfil order, send email ...
    return [200, '{"ok":true}'];
});

// $result = ['status' => 200, 'body' => '...', 'replayed' => false]
// A second delivery of the same $eventId returns the stored response with
// 'replayed' => true, and the closure never runs again.
```

The store works on SQLite, MySQL and Postgres — all it needs is the unique `event_id`.

## Laravel

```php
use IdempotentWebhook\Laravel\EnsureIdempotentWebhook;

Route::post('/webhooks/stripe', [StripeController::class, 'handle'])
    ->middleware(EnsureIdempotentWebhook::class . ':Stripe-Event-Id');
```

Run the migration in `database/migrations` to create the `webhook_events` table. The middleware adds an `X-Idempotent-Replayed: true|false` response header so you can see retries in your logs.

## Signature verification

```php
use IdempotentWebhook\SignatureVerifier;

$verifier = new SignatureVerifier($webhookSecret);
$verifier->verify($request->getContent(), $request->header('X-Signature')); // throws on mismatch
```

HMAC-SHA256, compared with `hash_equals()` (timing-safe).

## Design notes

- **The constraint is the lock.** Application-level "exists?" checks have a race window between SELECT and INSERT; a unique index does not.
- **In-flight duplicates** (a retry arriving while the original is still processing) get a `409` instead of a corrupt double-run.
- **Pluggable store** — `IdempotencyStore` is an interface; swap PDO for Redis/Eloquent without touching `WebhookGuard`.

## Tests

```bash
composer install
vendor/bin/phpunit
```

Covers single delivery, duplicate suppression (handler runs exactly once), distinct events, and signature verification.

## License

MIT — see [LICENSE](LICENSE).
