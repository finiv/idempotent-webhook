<?php

declare(strict_types=1);

namespace IdempotentWebhook;

use PDO;
use PDOException;

/**
 * PDO-backed store. Works on SQLite, MySQL and Postgres — the only requirement is
 * a UNIQUE constraint on `event_id`, which is what makes the claim race-safe.
 */
final class PdoIdempotencyStore implements IdempotencyStore
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /** Convenience for demos/tests; real apps use a framework migration. */
    public function migrate(): void
    {
        $this->pdo->exec(
            'CREATE TABLE IF NOT EXISTS webhook_events (
                event_id   TEXT PRIMARY KEY,
                status     INTEGER,
                body       TEXT,
                created_at TEXT NOT NULL
            )'
        );
    }

    public function claim(string $eventId): bool
    {
        try {
            $stmt = $this->pdo->prepare(
                'INSERT INTO webhook_events (event_id, created_at) VALUES (?, ?)'
            );
            $stmt->execute([$eventId, gmdate('c')]);

            return true;
        } catch (PDOException $e) {
            if ($this->isUniqueViolation($e)) {
                return false;
            }
            throw $e;
        }
    }

    public function remember(string $eventId, int $status, string $body): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE webhook_events SET status = ?, body = ? WHERE event_id = ?'
        );
        $stmt->execute([$status, $body, $eventId]);
    }

    public function fetch(string $eventId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT status, body FROM webhook_events WHERE event_id = ?'
        );
        $stmt->execute([$eventId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($row === false || $row['status'] === null) {
            return null; // unknown, or claimed but not yet finished
        }

        return ['status' => (int) $row['status'], 'body' => (string) $row['body']];
    }

    private function isUniqueViolation(PDOException $e): bool
    {
        // SQLSTATE 23000/23505 covers SQLite, MySQL and Postgres unique violations.
        return in_array($e->getCode(), ['23000', '23505'], true);
    }
}
