<?php

namespace App\Providers;

use App\Access\DefaultAccess;
use App\Models\User;
use App\Tenancy\Tenancy;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->scoped(Tenancy::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Queue::createPayloadUsing(function () {
            $business = app(Tenancy::class)->current();

            return $business ? ['business_uuid' => $business->uuid] : [];
        });

        Gate::before(function (mixed $user, string $ability): ?bool {
            if ($user instanceof User && array_key_exists($ability, DefaultAccess::PERMISSIONS)) {
                return $user->hasPermission($ability);
            }

            return null; // not a permission key: let policies decide
        });
    }
}
