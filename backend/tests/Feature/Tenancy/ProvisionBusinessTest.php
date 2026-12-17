<?php

use App\Enums\BusinessStatus;
use App\Models\Business;
use App\Models\CompanyProfile;
use App\Tenancy\ProvisionBusiness;
use App\Tenancy\Tenancy;
use App\Tenancy\TenantDatabaseManager;

function newBusiness(string $acronym): Business
{
    return Business::create([
        'name' => 'Test Business Ltd',
        'acronym' => $acronym,
        'domain' => "{$acronym}.localhost",
        'owner_email' => 'owner@test.test',
    ]);
}

afterEach(function () {
    $manager = new TenantDatabaseManager;
    foreach (['bf_tacme', 'bf_tacme_2', 'bf_tretry'] as $db) {
        $manager->drop($db);
    }
});

it('TEN-11 names the database after the acronym', function () {
    expect(app(TenantDatabaseManager::class)->generateName('tacme'))->toBe('bf_tacme');
});

it('TEN-11 adds a number when the name is already taken', function () {
    app(TenantDatabaseManager::class)->create('bf_tacme');

    expect(app(TenantDatabaseManager::class)->generateName('tacme'))->toBe('bf_tacme_2');
});

it('TEN-12 provisions database, migrations and company profile, then activates', function () {
    $business = app(ProvisionBusiness::class)->handle(newBusiness('tacme'));

    expect($business->status)->toBe(BusinessStatus::Active)
        ->and($business->database)->toBe('bf_tacme')
        ->and(app(TenantDatabaseManager::class)->exists('bf_tacme'))->toBeTrue();

    app(Tenancy::class)->initialize($business);
    expect(CompanyProfile::query()->sole()->legal_name)->toBe('Test Business Ltd');
});

it('TEN-13 marks the business failed and keeps the error', function () {
    $this->mock(TenantDatabaseManager::class, function ($mock) {
        $mock->shouldReceive('generateName')->andReturn('bf_tfail');
        $mock->shouldReceive('exists')->andReturn(false);
        $mock->shouldReceive('create')->andThrow(new RuntimeException('disk full'));
    });

    $business = newBusiness('tfail');

    expect(fn () => app(ProvisionBusiness::class)->handle($business))->toThrow(RuntimeException::class);

    $business->refresh();
    expect($business->status)->toBe(BusinessStatus::Failed)
        ->and($business->provisioning_error)->toBe('disk full');
});

it('TEN-13 can retry provisioning without duplicating anything', function () {
    $business = app(ProvisionBusiness::class)->handle(newBusiness('tretry'));
    $business->status = BusinessStatus::Failed;
    $business->save();

    app(ProvisionBusiness::class)->handle($business);

    app(Tenancy::class)->initialize($business);
    expect($business->status)->toBe(BusinessStatus::Active)
        ->and(CompanyProfile::query()->count())->toBe(1);
});
