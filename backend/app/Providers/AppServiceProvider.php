<?php

namespace App\Providers;

use App\Tenancy\Tenancy;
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
        // TEN-15: every job dispatched inside a business carries that business's uuid
        Queue::createPayloadUsing(function () {
            $business = app(Tenancy::class)->current();

            return $business ? ['business_uuid' => $business->uuid] : [];
        });
    }
}
