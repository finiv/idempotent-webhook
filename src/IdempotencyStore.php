<?php

declare(strict_types=1);

namespace IdempotentWebhook;

/**
 * Persistence contract for webhook idempotency.
 *
 * The whole design hinges on `claim()` being atomic: the storage layer (a unique
 * constraint, not application code) decides who is "first" for a given event id.
 */
interface IdempotencyStore
{
    /**
     * Atomically record that this event id is being processed.
     *
     * @return bool true if this caller claimed it first; false if it already existed.
     */
    public function claim(string $eventId): bool;

    /** Store the final response for a processed event so replays can return it. */
    public function remember(string $eventId, int $status, string $body): void;

    /**
     * Return the stored response for an event, or null if it was never stored
     * (unknown event, or claimed but still in flight).
     *
     * @return array{status:int, body:string}|null
     */
    public function fetch(string $eventId): ?array;
}
