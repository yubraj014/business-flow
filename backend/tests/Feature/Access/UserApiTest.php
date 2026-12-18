<?php

use App\Access\DefaultAccess;
use App\Models\Business;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Staff;
use App\Models\User;
use App\Notifications\UserInvited;
use App\Tenancy\Tenancy;
use App\Tenancy\TenantDatabaseManager;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;

const TUSR = 'http://tusr.localhost/api';

function usrUser(string $role, string $email): User
{
    $staff = Staff::create(['first_name' => 'Test', 'last_name' => $role, 'email' => $email]);

    return User::create([
        'staff_id' => $staff->id,
        'role_id' => Role::query()->where('name', $role)->firstOrFail()->id,
        'email' => $email,
        'password' => 'correct-horse',
    ]);
}

function usrOwner(): User
{
    return User::query()->where('email', 'owner@tusr.test')->firstOrFail();
}

/** @param list<string> $keys */
function usrRole(string $name, array $keys): Role
{
    $role = Role::create(['name' => $name]);
    $role->permissions()->sync(Permission::query()->whereIn('key', $keys)->pluck('id')->all());

    return $role;
}

function usrRoleId(string $name): int
{
    return (int) Role::query()->where('name', $name)->value('id');
}

beforeEach(function () {
    Notification::fake();

    $exit = Artisan::call('business:create', [
        'name' => 'User Test',
        'acronym' => 'tusr',
        'domain' => 'tusr.localhost',
        'owner_email' => 'owner@tusr.test',
    ]);
    expect($exit)->toBe(0);

    app(Tenancy::class)->initialize(Business::query()->where('acronym', 'tusr')->firstOrFail());
});

afterEach(function () {
    app(Tenancy::class)->end();
    (new TenantDatabaseManager)->drop('bf_tusr');
});

it('ACC-04, ACC-06: giving a staff member a login sends them an invitation', function () {
    Sanctum::actingAs(usrOwner());
    $staff = Staff::create(['first_name' => 'Mere', 'last_name' => 'Sales']);

    $this->postJson(TUSR.'/users', ['staff_id' => $staff->id, 'role_id' => usrRoleId('Salesperson'), 'email' => 'mere@tusr.test'])
        ->assertCreated()
        ->assertJsonPath('data.invitation_pending', true)
        ->assertJsonPath('data.role.name', 'Salesperson');

    Notification::assertSentTo(User::query()->where('email', 'mere@tusr.test')->firstOrFail(), UserInvited::class);
});

it('ACC-04: a staff member can have only one login', function () {
    $owner = usrOwner();
    Sanctum::actingAs($owner);

    $this->postJson(TUSR.'/users', ['staff_id' => $owner->staff_id, 'role_id' => usrRoleId('Salesperson'), 'email' => 'second@tusr.test'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('staff_id');
});

it('ACC-05: a login must have a role', function () {
    Sanctum::actingAs(usrOwner());
    $staff = Staff::create(['first_name' => 'Mere', 'last_name' => 'Sales']);

    $this->postJson(TUSR.'/users', ['staff_id' => $staff->id, 'email' => 'mere@tusr.test'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('role_id');
});

it('ACC-18: you cannot change your own role', function () {
    $owner = usrOwner();
    Sanctum::actingAs($owner);

    $this->putJson(TUSR.'/users/'.$owner->id.'/role', ['role_id' => usrRoleId('Manager')])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('role_id');
});

it('ACC-18: you cannot hand out permissions you do not have', function () {
    usrRole('Supervisor', ['staff.view', 'users.view', 'users.manage']);
    $supervisor = usrUser('Supervisor', 'sup@tusr.test');
    $sam = usrUser('Salesperson', 'sam@tusr.test');
    Sanctum::actingAs($supervisor);

    $this->putJson(TUSR.'/users/'.$sam->id.'/role', ['role_id' => usrRoleId('Admin')])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('role_id');
});

it('ACC-18: the last active Admin cannot be demoted or disabled', function () {
    usrRole('Deputy', DefaultAccess::permissionKeys()); // every permission, but not the protected Admin role
    Sanctum::actingAs(usrUser('Deputy', 'deputy@tusr.test'));
    $owner = usrOwner();

    $this->putJson(TUSR.'/users/'.$owner->id.'/role', ['role_id' => usrRoleId('Deputy')])->assertUnprocessable();
    $this->postJson(TUSR.'/users/'.$owner->id.'/disable')->assertUnprocessable();
    $this->deleteJson(TUSR.'/staff/'.$owner->staff_id)->assertUnprocessable();
});

it('ACC-18: you cannot disable yourself', function () {
    $owner = usrOwner();
    Sanctum::actingAs($owner);

    $this->postJson(TUSR.'/users/'.$owner->id.'/disable')->assertUnprocessable();
});

it('ACC-10: disabling a user ends their access immediately', function () {
    $sam = usrUser('Salesperson', 'sam@tusr.test');
    $token = $sam->createToken('test')->plainTextToken;
    Sanctum::actingAs(usrOwner());

    $this->postJson(TUSR.'/users/'.$sam->id.'/disable')
        ->assertOk()
        ->assertJsonPath('data.is_active', false);

    app('auth')->forgetGuards();
    $this->withToken($token)->getJson(TUSR.'/me')->assertUnauthorized();
});

it('a Salesperson cannot manage users', function () {
    Sanctum::actingAs(usrUser('Salesperson', 'sam@tusr.test'));
    $staff = Staff::create(['first_name' => 'Mere', 'last_name' => 'Sales']);

    $this->postJson(TUSR.'/users', ['staff_id' => $staff->id, 'role_id' => usrRoleId('Admin'), 'email' => 'mere@tusr.test'])
        ->assertForbidden();
});
