<?php

use App\Models\Business;
use App\Tenancy\Tenancy;
use Illuminate\Support\Facades\DB;

it('TEN-01 returns 404 for an unknown domain', function () {
    $this->getJson('http://nope.localhost/api/business')->assertNotFound();

    expect(DB::connection('tenant')->getDatabaseName())->toBeNull();
});

it('TEN-02 refuses businesses that are not active', function (string $status) {
    Business::factory()->create(['domain' => 'acme.localhost', 'status' => $status]);

    $this->getJson('http://acme.localhost/api/business')->assertForbidden();
})->with(['provisioning', 'suspended', 'failed']);

it('TEN-03 switches the tenant connection to the business database', function () {
    Business::factory()->active()->create([
        'name' => 'Acme Ltd', 'acronym' => 'acme', 'domain' => 'acme.localhost', 'database' => 'bf_acme',
    ]);

    $this->getJson('http://acme.localhost/api/business')
        ->assertOk()
        ->assertExactJson(['name' => 'Acme Ltd', 'acronym' => 'acme']);

    expect(app(Tenancy::class)->current()?->acronym)->toBe('acme')
        ->and(DB::connection('tenant')->getDatabaseName())->toBe('bf_acme');
});

it('TEN-04 ignores any business named in headers or the query string', function () {
    Business::factory()->active()->create(['acronym' => 'acme', 'domain' => 'acme.localhost', 'name' => 'Acme Ltd']);
    Business::factory()->active()->create(['acronym' => 'kiwi', 'domain' => 'kiwi.localhost', 'name' => 'Kiwi Ltd']);

    $this->getJson('http://acme.localhost/api/business?business=kiwi', ['X-Business' => 'kiwi'])
        ->assertOk()
        ->assertJson(['acronym' => 'acme']);
});
