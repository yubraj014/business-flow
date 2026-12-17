<?php

use App\Models\Business;
use App\Models\Role;
use App\Models\Staff;
use App\Models\User;
use App\Tenancy\Tenancy;
use App\Tenancy\TenantDatabaseManager;
use Illuminate\Support\Facades\Artisan;

function authBusiness(string $acronym): Business
{
    $exit = Artisan::call('business:create', [
        'name' => 'Auth '.$acronym,
        'acronym' => $acronym,
        'domain' => $acronym.'.localhost',
        'owner_email' => 'owner@'.$acronym.'.test',
    ]);
    expect($exit)->toBe(0);

    return Business::query()->where('acronym', $acronym)->firstOrFail();
}

/** @param array<string, mixed> $overrides */
function loginUser(array $overrides = []): User
{
    $staff = Staff::create(['first_name' => 'Sam', 'last_name' => 'Smith', 'email' => 'sam@tauth.test']);

    return User::create(array_merge([
        'staff_id' => $staff->id,
        'role_id' => Role::query()->where('name', 'Salesperson')->firstOrFail()->id,
        'email' => 'sam@tauth.test',
        'password' => 'correct-horse',
    ], $overrides));
}

const TAUTH = 'http://tauth.localhost/api';

beforeEach(function () {
    app(Tenancy::class)->initialize(authBusiness('tauth'));
});

afterEach(function () {
    app(Tenancy::class)->end();
    (new TenantDatabaseManager)->drop('bf_tauth');
    (new TenantDatabaseManager)->drop('bf_tauthb');
});

it('ACC-07: an active user logs in and gets a token', function () {
    loginUser();

    $this->postJson(TAUTH.'/auth/login', ['email' => 'SAM@tauth.test', 'password' => 'correct-horse'])
        ->assertOk()
        ->assertJsonStructure(['token', 'user' => ['id', 'email', 'name', 'role', 'permissions']]);

    expect(User::query()->where('email', 'sam@tauth.test')->value('last_login_at'))->not->toBeNull();
});

it('ACC-07: a disabled user cannot log in, even with the right password', function () {
    loginUser(['is_active' => false]);

    $this->postJson(TAUTH.'/auth/login', ['email' => 'sam@tauth.test', 'password' => 'correct-horse'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('email');
});

it('ACC-08: unknown email and wrong password get the same answer', function () {
    loginUser();

    $unknown = $this->postJson(TAUTH.'/auth/login', ['email' => 'nobody@tauth.test', 'password' => 'correct-horse']);
    $wrong = $this->postJson(TAUTH.'/auth/login', ['email' => 'sam@tauth.test', 'password' => 'wrong-password']);

    $unknown->assertUnprocessable();
    $wrong->assertUnprocessable();
    expect($unknown->json('errors.email'))->toBe($wrong->json('errors.email'));
});

it('ACC-08: the 6th attempt within a minute is rejected', function () {
    loginUser();

    foreach (range(1, 5) as $attempt) {
        $this->postJson(TAUTH.'/auth/login', ['email' => 'sam@tauth.test', 'password' => 'wrong-password'])
            ->assertUnprocessable();
    }

    $this->postJson(TAUTH.'/auth/login', ['email' => 'sam@tauth.test', 'password' => 'wrong-password'])
        ->assertTooManyRequests();
});

it('TEN-14: an invited user with no password yet cannot log in', function () {
    loginUser(['password' => null]);

    $this->postJson(TAUTH.'/auth/login', ['email' => 'sam@tauth.test', 'password' => 'anything'])
        ->assertUnprocessable();
});

it('ACC-19: /me returns the effective permissions', function () {
    $user = loginUser();
    $user->revokePermission('sales.discount');
    $token = $user->createToken('test')->plainTextToken;

    $permissions = $this->withToken($token)->getJson(TAUTH.'/me')->assertOk()->json('user.permissions');

    expect($permissions)->toContain('sales.create')->not->toContain('sales.discount');
});

it('logout revokes the token', function () {
    $token = loginUser()->createToken('test')->plainTextToken;

    $this->withToken($token)->postJson(TAUTH.'/auth/logout')->assertNoContent();

    app('auth')->forgetGuards(); // tests reuse one app, so forget the user remembered from the last request
    $this->withToken($token)->getJson(TAUTH.'/me')->assertUnauthorized();
});

it('ACC-10: disabling a user rejects their next request', function () {
    $user = loginUser();
    $token = $user->createToken('test')->plainTextToken;
    $this->withToken($token)->getJson(TAUTH.'/me')->assertOk();

    $user->update(['is_active' => false]);

    app('auth')->forgetGuards();
    $this->withToken($token)->getJson(TAUTH.'/me')->assertUnauthorized();
});

it('TEN-06, TEN-07: a login or token from one business is refused at another', function () {
    authBusiness('tauthb'); // provisioning ends tenancy, so switch back to tauth afterwards
    app(Tenancy::class)->initialize(Business::query()->where('acronym', 'tauth')->firstOrFail());

    $token = loginUser()->createToken('test')->plainTextToken;

    $this->postJson('http://tauthb.localhost/api/auth/login', ['email' => 'sam@tauth.test', 'password' => 'correct-horse'])
        ->assertUnprocessable();

    $this->withToken($token)->getJson('http://tauthb.localhost/api/me')->assertUnauthorized();
});
