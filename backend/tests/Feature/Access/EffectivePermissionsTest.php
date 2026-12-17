<?php

use App\Models\Business;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Staff;
use App\Models\User;
use App\Tenancy\Tenancy;
use App\Tenancy\TenantDatabaseManager;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

function userWithRole(string $role, string $email): User
{
    $staff = Staff::create(['first_name' => 'Test', 'last_name' => $role, 'email' => $email]);

    return User::create([
        'staff_id' => $staff->id,
        'role_id' => Role::query()->where('name', $role)->firstOrFail()->id,
        'email' => $email,
    ]);
}

beforeEach(function () {
    $exit = Artisan::call('business:create', [
        'name' => 'Permission Test',
        'acronym' => 'tperm',
        'domain' => 'tperm.localhost',
        'owner_email' => 'owner@tperm.test',
    ]);
    expect($exit)->toBe(0);

    app(Tenancy::class)->initialize(Business::query()->where('acronym', 'tperm')->firstOrFail());
});

afterEach(function () {
    app(Tenancy::class)->end();
    (new TenantDatabaseManager)->drop('bf_tperm');
});

it('ACC-14: a grant adds a permission for that user only', function () {
    $sam = userWithRole('Salesperson', 'sam@tperm.test');
    $other = userWithRole('Salesperson', 'other@tperm.test');

    $sam->grantPermission('payments.record');

    expect($sam->can('payments.record'))->toBeTrue()
        ->and($other->can('payments.record'))->toBeFalse();
});

it('ACC-14: a revoke removes a role permission for that user only', function () {
    $ana = userWithRole('Salesperson', 'ana@tperm.test');
    $other = userWithRole('Salesperson', 'other@tperm.test');

    $ana->revokePermission('sales.discount');

    expect($ana->can('sales.discount'))->toBeFalse()
        ->and($other->can('sales.discount'))->toBeTrue();
});

it('ACC-15: granting after a revoke replaces it, leaving one row', function () {
    $ana = userWithRole('Salesperson', 'ana@tperm.test');

    $ana->revokePermission('payments.record');
    $ana->grantPermission('payments.record');

    expect($ana->can('payments.record'))->toBeTrue()
        ->and(DB::connection('tenant')->table('permission_user')->where('user_id', $ana->id)->count())->toBe(1);
});

it('ACC-15: a revoke still wins when the role later gains the permission', function () {
    $ana = userWithRole('Salesperson', 'ana@tperm.test');
    $ana->revokePermission('payments.record');

    $salesperson = Role::query()->where('name', 'Salesperson')->firstOrFail();
    $salesperson->permissions()->attach(Permission::query()->where('key', 'payments.record')->value('id'));

    expect(User::query()->findOrFail($ana->id)->can('payments.record'))->toBeFalse();
});

it('ACC-16: renaming a role changes nothing for its users', function () {
    $user = userWithRole('Accountant', 'acc@tperm.test');

    Role::query()->where('name', 'Accountant')->update(['name' => 'Bookkeeper']);

    expect(User::query()->findOrFail($user->id)->can('invoices.void'))->toBeTrue();
});

it('ACC-17: a grant records who made it and why', function () {
    $owner = User::query()->where('email', 'owner@tperm.test')->firstOrFail();
    $sam = userWithRole('Salesperson', 'sam@tperm.test');

    $sam->grantPermission('payments.record', $owner, 'Covers the till on Saturdays');

    $row = DB::connection('tenant')->table('permission_user')->where('user_id', $sam->id)->sole();
    expect($row->granted_by_user_id)->toBe($owner->id)
        ->and($row->reason)->toBe('Covers the till on Saturdays');
});

it('denies abilities that are not in the permission list', function () {
    $owner = User::query()->where('email', 'owner@tperm.test')->firstOrFail();

    expect($owner->can('anything.made.up'))->toBeFalse();
});
