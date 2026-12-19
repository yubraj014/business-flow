<?php

use App\Access\DefaultAccess;
use App\Models\Business;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Staff;
use App\Models\User;
use App\Tenancy\Tenancy;
use App\Tenancy\TenantDatabaseManager;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;

const TROLE = 'http://trole.localhost/api';

function roleApiUser(string $role, string $email): User
{
    $staff = Staff::create(['first_name' => 'Test', 'last_name' => $role, 'email' => $email]);

    return User::create([
        'staff_id' => $staff->id,
        'role_id' => Role::query()->where('name', $role)->firstOrFail()->id,
        'email' => $email,
        'password' => 'correct-horse',
    ]);
}

function roleApiOwner(): User
{
    return User::query()->where('email', 'owner@trole.test')->firstOrFail();
}

function roleApiRole(string $name): Role
{
    return Role::query()->where('name', $name)->firstOrFail();
}

/** A delegate who manages roles but doesn't hold sales.discount. */
function roleApiDelegate(): User
{
    $role = Role::create(['name' => 'Access manager']);
    $role->permissions()->sync(Permission::query()
        ->whereIn('key', ['roles.view', 'roles.manage', 'users.view', 'sales.create', 'payments.record'])
        ->pluck('id')->all());

    return roleApiUser('Access manager', 'delegate@trole.test');
}

beforeEach(function () {
    Notification::fake();

    $exit = Artisan::call('business:create', [
        'name' => 'Role Test',
        'acronym' => 'trole',
        'domain' => 'trole.localhost',
        'owner_email' => 'owner@trole.test',
    ]);
    expect($exit)->toBe(0);

    app(Tenancy::class)->initialize(Business::query()->where('acronym', 'trole')->firstOrFail());
});

afterEach(function () {
    app(Tenancy::class)->end();
    (new TenantDatabaseManager)->drop('bf_trole');
});

it('ACC-11: lists the fixed permissions, and there is no way to create one', function () {
    Sanctum::actingAs(roleApiOwner());

    $this->getJson(TROLE.'/permissions')->assertOk()->assertJsonCount(count(DefaultAccess::PERMISSIONS), 'data');
    $this->postJson(TROLE.'/permissions', ['key' => 'made.up'])->assertMethodNotAllowed();
});

it('ACC-13: an admin creates a custom role and gives it to a user', function () {
    Sanctum::actingAs(roleApiOwner());
    $sam = roleApiUser('Salesperson', 'sam@trole.test');

    $roleId = $this->postJson(TROLE.'/roles', [
        'name' => 'Senior sales',
        'permissions' => ['sales.create', 'sales.discount'],
    ])->assertCreated()->assertJsonPath('data.permissions', ['sales.create', 'sales.discount'])->json('data.id');

    $this->putJson(TROLE.'/users/'.$sam->id.'/role', ['role_id' => $roleId])->assertOk();
    expect(User::query()->findOrFail($sam->id)->can('sales.discount'))->toBeTrue();
});

it('ACC-13: a role still given to users cannot be deleted, an unused one can', function () {
    Sanctum::actingAs(roleApiOwner());
    roleApiUser('Driver', 'driver@trole.test');
    $unused = Role::create(['name' => 'Unused']);

    $this->deleteJson(TROLE.'/roles/'.roleApiRole('Driver')->id)->assertUnprocessable();
    $this->deleteJson(TROLE.'/roles/'.$unused->id)->assertNoContent();
});

it('ACC-12: the Admin role cannot be deleted or have its permissions changed', function () {
    Sanctum::actingAs(roleApiOwner());
    $admin = roleApiRole('Admin');

    $this->deleteJson(TROLE.'/roles/'.$admin->id)->assertUnprocessable();
    $this->putJson(TROLE.'/roles/'.$admin->id, ['name' => 'Admin', 'permissions' => []])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('permissions');
});

it('ACC-12, ACC-16: renaming the Admin role keeps everything working', function () {
    $owner = roleApiOwner();
    Sanctum::actingAs($owner);

    $this->putJson(TROLE.'/roles/'.roleApiRole('Admin')->id, ['name' => 'Owner'])->assertOk();

    expect(User::query()->findOrFail($owner->id)->can('roles.manage'))->toBeTrue();
});

it('ACC-18: a delegate cannot add a permission they do not hold to a role', function () {
    Sanctum::actingAs(roleApiDelegate());

    $this->postJson(TROLE.'/roles', ['name' => 'Discounters', 'permissions' => ['sales.discount']])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('permissions');
});

it('ACC-18: nobody can change the permissions of their own role', function () {
    $delegate = roleApiDelegate();
    Sanctum::actingAs($delegate);

    $this->putJson(TROLE.'/roles/'.$delegate->role_id, ['name' => 'Access manager', 'permissions' => ['roles.view']])
        ->assertUnprocessable();
});

it('ACC-15, ACC-17: grant then revoke through the API keeps one row and records who and why', function () {
    $owner = roleApiOwner();
    Sanctum::actingAs($owner);
    $sam = roleApiUser('Salesperson', 'sam@trole.test');

    $this->putJson(TROLE.'/users/'.$sam->id.'/permissions/payments.record', ['type' => 'grant', 'reason' => 'Covers the till'])
        ->assertOk()
        ->assertJsonPath('data.overrides.0.reason', 'Covers the till');

    $effective = $this->putJson(TROLE.'/users/'.$sam->id.'/permissions/payments.record', ['type' => 'revoke'])
        ->assertOk()
        ->json('data.effective');

    $rows = DB::connection('tenant')->table('permission_user')->where('user_id', $sam->id)->get();
    expect($effective)->not->toContain('payments.record')
        ->and($rows)->toHaveCount(1)
        ->and($rows->first()->type)->toBe('revoke')
        ->and($rows->first()->granted_by_user_id)->toBe($owner->id);
});

it('ACC-18: you cannot grant yourself a permission or override an Admin', function () {
    $delegate = roleApiDelegate();
    Sanctum::actingAs($delegate);

    $this->putJson(TROLE.'/users/'.$delegate->id.'/permissions/payments.record', ['type' => 'grant'])->assertUnprocessable();
    $this->putJson(TROLE.'/users/'.roleApiOwner()->id.'/permissions/payments.record', ['type' => 'revoke'])->assertUnprocessable();
});

it('ACC-18: a delegate cannot grant a permission they do not hold', function () {
    Sanctum::actingAs(roleApiDelegate());
    $sam = roleApiUser('Driver', 'driver@trole.test');

    $this->putJson(TROLE.'/users/'.$sam->id.'/permissions/sales.discount', ['type' => 'grant'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('permission');
});

it('a Salesperson cannot see or change roles', function () {
    Sanctum::actingAs(roleApiUser('Salesperson', 'sam@trole.test'));

    $this->getJson(TROLE.'/roles')->assertForbidden();
    $this->postJson(TROLE.'/roles', ['name' => 'Mine', 'permissions' => []])->assertForbidden();
});
