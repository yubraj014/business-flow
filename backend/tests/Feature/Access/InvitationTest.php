<?php

use App\Models\Business;
use App\Models\User;
use App\Notifications\UserInvited;
use App\Tenancy\Tenancy;
use App\Tenancy\TenantDatabaseManager;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/** @return array{0: User, 1: string} the owner and the link from their email */
function provisionInviteBusiness(): array
{
    Notification::fake();

    $exit = Artisan::call('business:create', [
        'name' => 'Invite Test',
        'acronym' => 'tinv',
        'domain' => 'tinv.localhost',
        'owner_email' => 'owner@tinv.test',
    ]);
    expect($exit)->toBe(0);

    app(Tenancy::class)->initialize(Business::query()->where('acronym', 'tinv')->firstOrFail());
    $owner = User::query()->sole();

    $url = '';
    Notification::assertSentTo($owner, UserInvited::class, function (UserInvited $notification) use (&$url) {
        $url = $notification->url;

        return true;
    });

    return [$owner, $url];
}

function tokenFromUrl(string $url): string
{
    parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

    return (string) $query['token'];
}

const TINV = 'http://tinv.localhost/api';

afterEach(function () {
    app(Tenancy::class)->end();
    (new TenantDatabaseManager)->drop('bf_tinv');
});

it('TEN-14: provisioning emails the owner a link to their own business domain', function () {
    [, $url] = provisionInviteBusiness();

    expect($url)->toStartWith('http://tinv.localhost:5173/accept-invitation?token=');
});

it('TEN-14, ACC-06: the owner sets a password with the link and can then log in', function () {
    [, $url] = provisionInviteBusiness();

    $this->postJson(TINV.'/auth/accept-invitation', [
        'token' => tokenFromUrl($url),
        'password' => 'kauri-tree-42',
        'password_confirmation' => 'kauri-tree-42',
    ])->assertNoContent();

    $this->postJson(TINV.'/auth/login', ['email' => 'owner@tinv.test', 'password' => 'kauri-tree-42'])
        ->assertOk()
        ->assertJsonPath('user.role', 'Admin');
});

it('ACC-06: an invitation link works only once', function () {
    [, $url] = provisionInviteBusiness();
    $payload = ['token' => tokenFromUrl($url), 'password' => 'kauri-tree-42', 'password_confirmation' => 'kauri-tree-42'];

    $this->postJson(TINV.'/auth/accept-invitation', $payload)->assertNoContent();
    $this->postJson(TINV.'/auth/accept-invitation', $payload)->assertUnprocessable();
});

it('ACC-06: an expired invitation link is refused', function () {
    [, $url] = provisionInviteBusiness();

    $this->travel(73)->hours();

    $this->postJson(TINV.'/auth/accept-invitation', [
        'token' => tokenFromUrl($url),
        'password' => 'kauri-tree-42',
        'password_confirmation' => 'kauri-tree-42',
    ])->assertUnprocessable()->assertJsonValidationErrors('token');
});

it('only a hash of the token is stored', function () {
    [, $url] = provisionInviteBusiness();

    expect(DB::connection('tenant')->table('user_invitations')->value('token'))
        ->toBe(hash('sha256', tokenFromUrl($url)));
});
