<?php

declare(strict_types=1);

namespace IdempotentWebhook\Laravel;

use Closure;
use IdempotentWebhook\PdoIdempotencyStore;
use IdempotentWebhook\WebhookGuard;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * Laravel middleware: makes any webhook route idempotent.
 *
 * Register the route with the event-id header name:
 *   Route::post('/webhooks/stripe', [StripeController::class, 'handle'])
 *       ->middleware(EnsureIdempotentWebhook::class . ':Stripe-Event-Id');
 *
 * On the first delivery the controller runs and its response is stored. Any retry
 * carrying the same event id returns the stored response WITHOUT touching the
 * controller — so no double charge, no duplicate email.
 */
final class EnsureIdempotentWebhook
{
    public function handle(Request $request, Closure $next, string $headerName = 'X-Event-Id'): Response
    {
        $eventId = $request->header($headerName) ?? $request->input('id');

        if (!is_string($eventId) || $eventId === '') {
            return response()->json(['message' => "Missing webhook event id ({$headerName})"], 400);
        }

        $guard = new WebhookGuard(new PdoIdempotencyStore(DB::connection()->getPdo()));

        $result = $guard->handle($eventId, static function () use ($next, $request): array {
            $response = $next($request);

            return [$response->getStatusCode(), (string) $response->getContent()];
        });

        return response($result['body'], $result['status'])
            ->header('X-Idempotent-Replayed', $result['replayed'] ? 'true' : 'false');
    }
}
