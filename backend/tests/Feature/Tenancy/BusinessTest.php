<?php

use App\Enums\BusinessStatus;
use App\Models\Business;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

function makeBusiness(array $overrides = []): Business
{
    return Business::forceCreate(array_merge([
        'name' => 'Acme Ltd',
        'acronym' => 'acme',
        'domain' => 'acme.localhost',
        'database' => 'bf_acme',
        'owner_email' => 'owner@acme.test',
    ], $overrides));
}

it('creates a new business as provisioning, with a uuid', function () {
    $business = makeBusiness();

    expect($business->status)->toBe(BusinessStatus::Provisioning)
        ->and($business->uuid)->not->toBeEmpty()
        ->and($business->isActive())->toBeFalse();
});

it('TEN-02 treats only active businesses as accepting requests', function () {
    expect(BusinessStatus::Active->acceptsRequests())->toBeTrue()
        ->and(BusinessStatus::Provisioning->acceptsRequests())->toBeFalse()
        ->and(BusinessStatus::Suspended->acceptsRequests())->toBeFalse()
        ->and(BusinessStatus::Failed->acceptsRequests())->toBeFalse();
});

it('TEN-10 rejects a duplicate domain', function () {
    makeBusiness();

    expect(fn () => makeBusiness(['acronym' => 'acme2', 'database' => 'bf_acme2']))
        ->toThrow(UniqueConstraintViolationException::class);
});

it('TEN-10 rejects a duplicate acronym', function () {
    makeBusiness();

    expect(fn () => makeBusiness(['domain' => 'other.localhost', 'database' => 'bf_other']))
        ->toThrow(UniqueConstraintViolationException::class);
});

it('TEN-10 rejects an acronym that is not lowercase letters and numbers', function (string $acronym) {
    expect(fn () => makeBusiness(['acronym' => $acronym]))->toThrow(QueryException::class);
})->with(['Acme', 'acme ltd', 'acme-ltd', 'acme!']);

it('rejects an unknown status at the database level', function () {
    $business = makeBusiness();

    expect(fn () => DB::connection('central')->table('businesses')
        ->where('id', $business->id)->update(['status' => 'deleted']))
        ->toThrow(QueryException::class);
});

it('TEN-11 never lets the database name be mass assigned', function () {
    $business = new Business([
        'name' => 'Evil Ltd',
        'acronym' => 'evil',
        'domain' => 'evil.localhost',
        'owner_email' => 'x@evil.test',
        'database' => 'bf_acme',
        'status' => 'active',
    ]);

    expect($business->database)->toBeNull()
        ->and($business->status)->toBe(BusinessStatus::Provisioning);
});
