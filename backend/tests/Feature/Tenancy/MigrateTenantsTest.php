<?php

use App\Enums\BusinessStatus;
use App\Models\Business;
use App\Tenancy\ProvisionBusiness;
use App\Tenancy\TenantDatabaseManager;

afterEach(function () {
    $manager = new TenantDatabaseManager;
    foreach (['bf_tmiga', 'bf_tmigb', 'bf_tmissing'] as $db) {
        $manager->drop($db);
    }
});

function provisioned(string $acronym): Business
{
    return app(ProvisionBusiness::class)->handle(
        Business::factory()->create(['acronym' => $acronym, 'domain' => "{$acronym}.localhost", 'database' => null])
    );
}

it('TEN-20 migrates every active business and skips the others', function () {
    provisioned('tmiga');
    $b = provisioned('tmigb');
    $b->status = BusinessStatus::Suspended;
    $b->save();

    $this->artisan('tenants:migrate')
        ->expectsOutputToContain('tmiga')
        ->doesntExpectOutputToContain('tmigb')
        ->expectsOutputToContain('1 migrated, 0 failed.')
        ->assertSuccessful();
});

it('TEN-20 keeps going when one business fails, and reports it', function () {
    provisioned('tmiga');
    Business::factory()->active()->create(['acronym' => 'tmissing', 'database' => 'bf_tmissing']); // no such database

    $this->artisan('tenants:migrate')
        ->expectsOutputToContain('tmissing')
        ->expectsOutputToContain('1 migrated, 1 failed.')
        ->assertFailed();
});

it('TEN-20 is safe to run twice', function () {
    provisioned('tmiga');

    $this->artisan('tenants:migrate')->assertSuccessful();
    $this->artisan('tenants:migrate')->assertSuccessful();
});
