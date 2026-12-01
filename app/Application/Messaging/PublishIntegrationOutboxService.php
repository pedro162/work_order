<?php

declare(strict_types=1);

namespace App\Application\Messaging;

use App\Application\Messaging\Contracts\EventPublisherInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

final readonly class PublishIntegrationOutboxService
{
    public function __construct(
        private EventPublisherInterface $publisher
    ) {
    }

    public function execute(int $limit = 100): int
    {
        $limit = max(1, min(1000, $limit));

        $ids = DB::table('integration_outbox')
            ->whereNull('published_at')
            ->where(function ($query): void {
                $query->whereNull('next_attempt_at')
                    ->orWhere('next_attempt_at', '<=', now());
            })
            ->where(function ($query): void {
                $query->whereNull('locked_until')
                    ->orWhere('locked_until', '<=', now());
            })
            ->orderBy('id')
            ->limit($limit)
            ->pluck('id');

        $processed = 0;

        foreach ($ids as $id) {
            $reservation = $this->reserve((int) $id);

            if ($reservation === null) {
                continue;
            }

            $row = $reservation['row'];
            $token = $reservation['token'];

            try {
                $event = IntegrationEvent::fromJson(
                    $row->body
                );

                $this->publisher->publish($event);

                $updated = DB::table('integration_outbox')
                    ->where('id', $row->id)
                    ->where('lock_token', $token)
                    ->whereNull('published_at')
                    ->update([
                        'published_at' => now(),
                        'locked_until' => null,
                        'lock_token' => null,
                        'last_error' => null,
                        'updated_at' => now(),
                    ]);

                if ($updated !== 1) {
                    // The broker may already have received
                    // the event. Keep consumer idempotency.
                    report(new \RuntimeException(
                        "Outbox reservation lost: {$row->id}"
                    ));
                }

                $processed++;
            } catch (Throwable $exception) {
                $this->recordFailure(
                    (int) $row->id,
                    $token,
                    (int) $row->attempts,
                    $exception
                );

                report($exception);
            }
        }

        return $processed;
    }

    private function reserve(int $id): ?array
    {
        return DB::transaction(function () use ($id): ?array {
            $row = DB::table('integration_outbox')
                ->where('id', $id)
                ->lockForUpdate()
                ->first();

            if ($row === null || $row->published_at !== null) {
                return null;
            }

            $now = now();

            if (
                $row->locked_until !== null
                && $row->locked_until > $now->toDateTimeString()
            ) {
                return null;
            }

            if (
                $row->next_attempt_at !== null
                && $row->next_attempt_at > $now->toDateTimeString()
            ) {
                return null;
            }

            $token = (string) Str::uuid();

            DB::table('integration_outbox')
                ->where('id', $id)
                ->update([
                    'lock_token' => $token,
                    'locked_until' => $now->copy()->addSeconds(
                        max(30, (int) config(
                            'integration_outbox.lock_seconds',
                            120
                        ))
                    ),
                    'updated_at' => $now,
                ]);

            return [
                'row' => $row,
                'token' => $token,
            ];
        });
    }

    private function recordFailure(
        int $id,
        string $token,
        int $attempts,
        Throwable $exception
    ): void {
        $attempt = $attempts + 1;

        $backoff = min(
            max(1, (int) config(
                'integration_outbox.max_backoff_seconds',
                3600
            )),
            2 ** min(10, $attempt)
        );

        DB::table('integration_outbox')
            ->where('id', $id)
            ->where('lock_token', $token)
            ->whereNull('published_at')
            ->update([
                'attempts' => DB::raw('attempts + 1'),
                'last_error' => mb_substr(
                    $exception->getMessage(),
                    0,
                    1000
                ),
                'next_attempt_at' => now()->addSeconds($backoff),
                'locked_until' => null,
                'lock_token' => null,
                'updated_at' => now(),
            ]);
    }
}
