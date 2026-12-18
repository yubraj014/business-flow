<?php

namespace App\Tenancy;

use App\Access\CreateFirstAdmin;
use App\Access\InviteUser;
use App\Access\SeedDefaultAccess;
use App\Enums\BusinessStatus;
use App\Models\Business;
use App\Models\CompanyProfile;
use Illuminate\Support\Facades\Artisan;
use Throwable;

/**
 * TEN-11..13: create the business's database, migrate it, create its
 * company profile, then mark it active. Safe to run again after a failure.
 */
class ProvisionBusiness
{
    public function __construct(
        private TenantDatabaseManager $databases,
        private Tenancy $tenancy,
    ) {}

    public function handle(Business $business): Business
    {
        try {
            if ($business->database === null) {
                $business->database = $this->databases->generateName($business->acronym);
                $business->save();
            }

            if (! $this->databases->exists($business->database)) {
                $this->databases->create($business->database);
            }

            $this->tenancy->initialize($business);

            Artisan::call('migrate', [
                '--database' => 'tenant',
                '--path' => 'database/migrations/tenant',
                '--force' => true,
            ]);

            CompanyProfile::query()->firstOrCreate([], ['legal_name' => $business->name]);
            (new SeedDefaultAccess)->run();
            $owner = (new CreateFirstAdmin)->run($business->owner_email);

            if ($owner->password === null) { // a retry must not re-invite an owner who already set a password
                (new InviteUser)->run($owner, $business);
            }
            $business->status = BusinessStatus::Active;
            $business->provisioning_error = null;
            $business->save();
        } catch (Throwable $e) {
            $business->status = BusinessStatus::Failed;
            $business->provisioning_error = $e->getMessage();
            $business->save();

            throw $e;
        } finally {
            $this->tenancy->end();
        }

        return $business;
    }
}
