<?php

namespace App\Console\Commands;

use App\Enums\BusinessStatus;
use App\Models\Business;
use App\Tenancy\Tenancy;
use App\Tenancy\TenantDatabaseManager;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use RuntimeException;
use Throwable;

/**
 * TEN-20: run tenant migrations in every active business database.
 * One failure doesn't stop the others; re-running is safe.
 */
class MigrateTenants extends Command
{
    protected $signature = 'tenants:migrate {--business= : Only this business (acronym)}';

    protected $description = 'Run tenant migrations for every active business';

    public function handle(Tenancy $tenancy, TenantDatabaseManager $databases): int
    {
        $businesses = Business::query()
            ->where('status', BusinessStatus::Active)
            ->when($this->option('business'), fn ($q, $acronym) => $q->where('acronym', $acronym))
            ->orderBy('id')
            ->get();

        $failed = [];

        foreach ($businesses as $business) {
            try {
                // Never let `migrate` silently create a database that should already exist.
                if ($business->database === null || ! $databases->exists($business->database)) {
                    throw new RuntimeException("database {$business->database} does not exist");
                }

                $tenancy->initialize($business);

                $code = Artisan::call('migrate', [
                    '--database' => 'tenant',
                    '--path' => 'database/migrations/tenant',
                    '--force' => true,
                ]);

                if ($code !== self::SUCCESS) {
                    throw new RuntimeException(trim(Artisan::output()));
                }

                $this->info("✔ {$business->acronym} ({$business->database})");
            } catch (Throwable $e) {
                $failed[] = $business->acronym;
                $this->error("✘ {$business->acronym}: {$e->getMessage()}");
            } finally {
                $tenancy->end();
            }
        }

        $this->line(sprintf('%d migrated, %d failed.', $businesses->count() - count($failed), count($failed)));

        return $failed === [] ? self::SUCCESS : self::FAILURE;
    }
}
