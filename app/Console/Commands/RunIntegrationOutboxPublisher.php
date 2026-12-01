<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Application\Messaging\PublishIntegrationOutboxService;
use Throwable;

class RunIntegrationOutboxPublisher extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'integration:run-outbox-publisher
        {--limit= : Maximum number of events per batch}
        {--sleep= : Idle interval in milliseconds}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Continuously publish integration outbox events';

    private bool $running = true;

    /**
     * Execute the console command.
     */
    public function handle(
        PublishIntegrationOutboxService $publisher
    ): int {
        $limit = max(
            1,
            min(
                1000,
                (int) (
                    $this->option('limit')
                    ?? config('integration_outbox.batch_size', 100)
                )
            )
        );

        $sleepMs = max(
            100,
            (int) (
                $this->option('sleep')
                ?? config('integration_outbox.poll_interval_ms', 2000)
            )
        );

        $this->registerSignalHandlers();

        $this->info('Integration Outbox Publisher started.');

        while ($this->running) {
            try {
                $processed = $publisher->execute($limit);

                if ($processed > 0) {
                    $this->info(
                        "Published {$processed} event(s)."
                    );
                }

                // Prevent CPU-intensive polling.
                if ($processed < $limit && $this->running) {
                    $this->sleep($sleepMs);
                }
            } catch (Throwable $exception) {
                report($exception);

                $this->error(
                    'Outbox publisher failure: '
                        . $exception->getMessage()
                );

                if ($this->running) {
                    $this->sleep($sleepMs);
                }
            }
        }

        $this->info('Integration Outbox Publisher stopped.');

        return self::SUCCESS;
    }

    private function registerSignalHandlers(): void
    {
        if (!extension_loaded('pcntl')) {
            throw new \RuntimeException(
                'The pcntl extension is required.'
            );
        }

        pcntl_async_signals(true);

        pcntl_signal(SIGTERM, function (): void {
            $this->running = false;
        });

        pcntl_signal(SIGINT, function (): void {
            $this->running = false;
        });
    }

    private function sleep(int $milliseconds): void
    {
        $remaining = $milliseconds;

        while ($this->running && $remaining > 0) {
            $step = min($remaining, 100);

            usleep($step * 1000);

            $remaining -= $step;
        }
    }
}
