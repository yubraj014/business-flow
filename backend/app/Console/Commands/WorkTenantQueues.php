<?php

namespace App\Console\Commands;

use App\Enums\BusinessStatus;
use App\Models\Business;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Process;

class WorkTenantQueues extends Command
{
    protected $signature = 'tenants:work {--sleep=5 : Seconds to wait between rounds}';

    protected $description = 'Keep processing the queue of every active business, one business at a time';

    private bool $shouldStop = false;

    public function handle(): int
    {
        // docker stop sends SIGTERM, Ctrl+C sends SIGINT: finish the current business, then exit
        $this->trap([SIGTERM, SIGINT], function () {
            $this->shouldStop = true;
        });

        $this->info('Tenant queue supervisor started.');

        while (! $this->stopRequested()) {
            $acronyms = Business::query()
                ->where('status', BusinessStatus::Active)
                ->orderBy('acronym')
                ->pluck('acronym');

            foreach ($acronyms as $acronym) {
                if ($this->stopRequested()) {
                    break;
                }

                $result = Process::timeout(120)->run(['php', 'artisan', 'tenants:work-one', $acronym]);

                if ($result->failed()) {
                    $this->error("[{$acronym}] ".trim($result->errorOutput() ?: $result->output()));
                }
            }

            if (! $this->stopRequested()) {
                sleep((int) $this->option('sleep'));
            }
        }

        $this->info('Tenant queue supervisor stopped.');

        return self::SUCCESS;
    }

    /**
     * Set asynchronously by the signal handler, so the value can change between calls.
     *
     * @phpstan-impure
     */
    private function stopRequested(): bool
    {
        return $this->shouldStop;
    }
}
