<?php

use App\Access\DefaultAccess;
use App\Access\SeedDefaultAccess;
use App\Models\Business;
use App\Models\JobTitle;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Tenancy\Tenancy;
use App\Tenancy\TenantDatabaseManager;
use Illuminate\Support\Facades\Artisan;

function provisionAccessBusiness(): Business
{
    $exit = Artisan::call('business:create', [
        'name' => 'Access Test',
        'acronym' => 'tacc',
        'domain' => 'tacc.localhost',
        'owner_email' => 'owner@tacc.test',
    ]);
    expect($exit)->toBe(0);

    $business = Business::query()->where('acronym', 'tacc')->firstOrFail();
    app(Tenancy::class)->initialize($business);

    return $business;
}

afterEach(function () {
    app(Tenancy::class)->end();
    (new TenantDatabaseManager)->drop('bf_tacc');
});

it('ACC-11: a new business has every permission from the fixed list', function () {
    provisionAccessBusiness();

    expect(Permission::query()->pluck('key')->sort()->values()->all())
        ->toBe(collect(DefaultAccess::permissionKeys())->sort()->values()->all());
});

it('ACC-12: default roles exist and Admin has every permission', function () {
    provisionAccessBusiness();

    expect(Role::query()->pluck('name')->sort()->values()->all())
        ->toBe(['Accountant', 'Admin', 'Driver', 'Manager', 'Salesperson']);

    $admin = Role::query()->where('name', 'Admin')->firstOrFail();
    expect($admin->is_system)->toBeTrue()
        ->and($admin->permissions()->count())->toBe(count(DefaultAccess::PERMISSIONS));

    $sales = Role::query()->where('name', 'Salesperson')->firstOrFail();
    expect($sales->permissions()->pluck('key')->all())
        ->toContain('sales.discount')
        ->not->toContain('payments.record');
});

it('ACC-02: default job titles exist and only Delivery driver can be assigned deliveries', function () {
    provisionAccessBusiness();

    expect(JobTitle::query()->where('is_driver', true)->pluck('name')->all())->toBe(['Delivery driver'])
        ->and(JobTitle::query()->count())->toBe(count(DefaultAccess::JOB_TITLES));
});

it('TEN-12, TEN-14: provisioning creates the owner as Admin with no password yet', function () {
    provisionAccessBusiness();

    $owner = User::query()->with(['role', 'staff.jobTitle'])->sole();

    expect($owner->email)->toBe('owner@tacc.test')
        ->and($owner->password)->toBeNull()
        ->and($owner->role->name)->toBe('Admin')
        ->and($owner->staff->jobTitle?->name)->toBe('Owner');
});

it('TEN-13: seeding again does not duplicate anything', function () {
    provisionAccessBusiness();

    (new SeedDefaultAccess)->run();

    expect(Permission::query()->count())->toBe(count(DefaultAccess::PERMISSIONS))
        ->and(Role::query()->count())->toBe(count(DefaultAccess::ROLES))
        ->and(JobTitle::query()->count())->toBe(count(DefaultAccess::JOB_TITLES));
});
