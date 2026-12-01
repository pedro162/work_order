<?php

declare(strict_types=1);

return [
    'batch_size' => (int) env('OUTBOX_BATCH_SIZE', 100),

    'poll_interval_ms' => (int) env(
        'OUTBOX_POLL_INTERVAL_MS',
        2000
    ),

    'lock_seconds' => (int) env(
        'OUTBOX_LOCK_SECONDS',
        120
    ),

    'max_backoff_seconds' => (int) env(
        'OUTBOX_MAX_BACKOFF_SECONDS',
        3600
    ),
];
