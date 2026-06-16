<?php

declare(strict_types=1);

namespace IdempotentWebhook;

/**
 * Runs a webhook handler at most once per event id.
 *
 * Flow:
 *   1. claim(eventId)  -> first caller wins (atomic, via unique constraint)
 *   2. run handler, remember its response
 *   3. any later delivery of the same event returns the stored response, never
 *      re-running the side effects.
 */
final class WebhookGuard
{
    public function __construct(private readonly IdempotencyStore $store)
    {
    }

    /**
     * @param callable():array{0:int,1:string} $handler returns [status, body]
     *
     * @return array{status:int, body:string, replayed:bool}
     */
    public function handle(string $eventId, callable $handler): array
    {
        if (!$this->store->claim($eventId)) {
            $previous = $this->store->fetch($eventId);

            if ($previous !== null) {
                return $previous + ['replayed' => true];
            }

            // Claimed by a concurrent delivery that hasn't finished yet.
            return [
                'status' => 409,
                'body' => '{"message":"duplicate delivery, original still processing"}',
                'replayed' => true,
            ];
        }

        [$status, $body] = $handler();
        $this->store->remember($eventId, $status, $body);

        return ['status' => $status, 'body' => $body, 'replayed' => false];
    }
}
