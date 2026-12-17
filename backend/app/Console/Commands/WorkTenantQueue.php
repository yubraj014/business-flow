<?php

namespace App\Console\Commands;

use App\Models\Business;
use App\Tenancy\Tenancy;
use Illuminate\Console\Command;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\Queue;
use RuntimeException;

/** TEN-15/16: process one business's queue, inside that business's database. */
class WorkTenantQueue extends Command
{
    protected $signature = 'tenants:work-one {business : Acronym} {--max-time=60}';

    protected $description = "Run one business's queued jobs, then exit";

    public function handle(Tenancy $tenancy): int
    {
        $business = Business::query()->where('acronym', $this->argument('business'))->first();

        if ($business === null || ! $business->isActive()) {             // TEN-16
            $this->warn("Skipped {$this->argument('business')}: not an active business.");

            return self::FAILURE;
        }

        $tenancy->initialize($business);

        Queue::before(function (JobProcessing $event) use ($business) {
            // Laravel resets "scoped" services between jobs, so set the business again.
            app(Tenancy::class)->initialize($business);

            $owner = $event->job->payload()['business_uuid'] ?? null;    // TEN-15
            if ($owner !== $business->uuid) {
                throw new RuntimeException("Job does not belong to business {$business->acronym}.");
            }
        });

        return $this->call('queue:work', [
            'connection' => 'tenant',
            '--stop-when-empty' => true,
            '--max-time' => $this->option('max-time'),
            '--tries' => 3,
        ]);
    }
}
