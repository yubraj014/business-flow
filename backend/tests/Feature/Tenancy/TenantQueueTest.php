<?php

use App\Enums\BusinessStatus;
use App\Models\Business;
use App\Models\CompanyProfile;
use App\Tenancy\ProvisionBusiness;
use App\Tenancy\Tenancy;
use App\Tenancy\TenantDatabaseManager;
use Illuminate\Support\Facades\DB;
use Tests\Fixtures\RenameCompanyJob;

afterEach(function () {
    $manager = new TenantDatabaseManager;
    foreach (['bf_tqa', 'bf_tqb'] as $db) {
        $manager->drop($db);
    }
});

function queueBusiness(string $acronym): Business
{
    return app(ProvisionBusiness::class)->handle(
        Business::factory()->create(['acronym' => $acronym, 'domain' => "{$acronym}.localhost", 'database' => null])
    );
}

function tradingNameOf(Business $business): ?string
{
    app(Tenancy::class)->initialize($business);

    return CompanyProfile::query()->sole()->trading_name;
}

it('TEN-17 stores a job in the business own database, stamped with its uuid', function () {
    $a = queueBusiness('tqa');

    app(Tenancy::class)->initialize($a);
    RenameCompanyJob::dispatch('Queued Ltd')->onConnection('tenant');

    $job = DB::connection('tenant')->table('jobs')->sole();
    expect(json_decode($job->payload, true)['business_uuid'])->toBe($a->uuid);
});

it('TEN-15 runs a job against its own business database only', function () {
    $a = queueBusiness('tqa');
    $b = queueBusiness('tqb');

    app(Tenancy::class)->initialize($a);
    RenameCompanyJob::dispatch('Queued Ltd')->onConnection('tenant');
    app(Tenancy::class)->end();

    $this->artisan('tenants:work-one', ['business' => 'tqa'])->assertSuccessful();

    expect(tradingNameOf($a))->toBe('Queued Ltd')
        ->and(tradingNameOf($b))->toBeNull();
});

it('TEN-16 does not run jobs for a business that is not active', function () {
    $a = queueBusiness('tqa');

    app(Tenancy::class)->initialize($a);
    RenameCompanyJob::dispatch('Queued Ltd')->onConnection('tenant');
    app(Tenancy::class)->end();

    $a->status = BusinessStatus::Suspended;
    $a->save();

    $this->artisan('tenants:work-one', ['business' => 'tqa'])->assertFailed();

    app(Tenancy::class)->initialize($a);
    expect(DB::connection('tenant')->table('jobs')->count())->toBe(1)
        ->and(CompanyProfile::query()->sole()->trading_name)->toBeNull();
});
