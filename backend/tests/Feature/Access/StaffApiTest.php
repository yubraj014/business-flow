<?php

use App\Models\Business;
use App\Models\JobTitle;
use App\Models\Role;
use App\Models\Staff;
use App\Models\User;
use App\Tenancy\Tenancy;
use App\Tenancy\TenantDatabaseManager;
use Illuminate\Support\Facades\Artisan;
use Laravel\Sanctum\Sanctum;

const TSTAFF = 'http://tstaff.localhost/api';

function staffApiUser(string $role, string $email): User
{
    $staff = Staff::create(['first_name' => 'Test', 'last_name' => $role, 'email' => $email]);

    return User::create([
        'staff_id' => $staff->id,
        'role_id' => Role::query()->where('name', $role)->firstOrFail()->id,
        'email' => $email,
        'password' => 'correct-horse',
    ]);
}

function staffApiOwner(): User
{
    return User::query()->where('email', 'owner@tstaff.test')->firstOrFail();
}

beforeEach(function () {
    $exit = Artisan::call('business:create', [
        'name' => 'Staff Test',
        'acronym' => 'tstaff',
        'domain' => 'tstaff.localhost',
        'owner_email' => 'owner@tstaff.test',
    ]);
    expect($exit)->toBe(0);

    app(Tenancy::class)->initialize(Business::query()->where('acronym', 'tstaff')->firstOrFail());
});

afterEach(function () {
    app(Tenancy::class)->end();
    (new TenantDatabaseManager)->drop('bf_tstaff');
});

it('ACC-01: staff can be added with just a name and phone, without a login', function () {
    Sanctum::actingAs(staffApiOwner());

    $this->postJson(TSTAFF.'/staff', ['first_name' => 'Tama', 'last_name' => 'Driver', 'phone' => '+64211234567'])
        ->assertCreated()
        ->assertJsonPath('data.name', 'Tama Driver')
        ->assertJsonPath('data.has_login', false);
});

it('ACC-02: the driver list only shows active staff whose job title can take deliveries', function () {
    Sanctum::actingAs(staffApiOwner());
    $driverTitle = JobTitle::query()->where('is_driver', true)->firstOrFail();

    Staff::create(['first_name' => 'Tama', 'last_name' => 'Driver', 'job_title_id' => $driverTitle->id]);
    Staff::create(['first_name' => 'Old', 'last_name' => 'Driver', 'job_title_id' => $driverTitle->id, 'is_active' => false]);
    Staff::create(['first_name' => 'Mere', 'last_name' => 'Sales']);

    $names = collect($this->getJson(TSTAFF.'/staff?drivers=1')->assertOk()->json('data'))->pluck('name')->all();

    expect($names)->toBe(['Tama Driver']);
});

it('ACC-03: deleting staff keeps the record and ends their login at once', function () {
    $sam = staffApiUser('Salesperson', 'sam@tstaff.test');
    $token = $sam->createToken('test')->plainTextToken;

    Sanctum::actingAs(staffApiOwner());
    $this->deleteJson(TSTAFF.'/staff/'.$sam->staff_id)->assertNoContent();

    expect(Staff::query()->find($sam->staff_id))->toBeNull()
        ->and(Staff::query()->withTrashed()->find($sam->staff_id))->not->toBeNull();

    app('auth')->forgetGuards();
    $this->withToken($token)->getJson(TSTAFF.'/me')->assertUnauthorized();
});

it('stops you deleting your own staff record', function () {
    $owner = staffApiOwner();
    Sanctum::actingAs($owner);

    $this->deleteJson(TSTAFF.'/staff/'.$owner->staff_id)->assertUnprocessable();
});

it('ACC-19: the backend refuses staff changes without staff.manage', function () {
    Sanctum::actingAs(staffApiUser('Manager', 'manager@tstaff.test')); // Manager can view staff, not manage

    $this->getJson(TSTAFF.'/staff')->assertOk();
    $this->postJson(TSTAFF.'/staff', ['first_name' => 'No', 'last_name' => 'Way'])->assertForbidden();
});

it('refuses staff listing without staff.view', function () {
    Sanctum::actingAs(staffApiUser('Salesperson', 'sam@tstaff.test'));

    $this->getJson(TSTAFF.'/staff')->assertForbidden();
});

it('job title names are unique regardless of case', function () {
    Sanctum::actingAs(staffApiOwner());

    $this->postJson(TSTAFF.'/job-titles', ['name' => 'delivery DRIVER'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('name');
});

it('a job title used by staff cannot be deleted', function () {
    Sanctum::actingAs(staffApiOwner());
    $title = JobTitle::query()->where('name', 'Owner')->firstOrFail(); // the owner's own title

    $this->deleteJson(TSTAFF.'/job-titles/'.$title->id)->assertUnprocessable();
});
