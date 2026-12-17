<?php

namespace App\Providers;

use App\Access\DefaultAccess;
use App\Models\PersonalAccessToken;
use App\Models\User;
use App\Tenancy\Tenancy;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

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

        Sanctum::usePersonalAccessTokenModel(PersonalAccessToken::class);

        Sanctum::authenticateAccessTokensUsing(function ($token, bool $isValid): bool {
            return $isValid && $token->tokenable instanceof User && $token->tokenable->canLogIn();
        });

        // 5 attempts a minute per email + IP, separately for each business domain.
        RateLimiter::for('login', function (Request $request) {
            return Limit::perMinute(5)->by(
                Str::lower((string) $request->input('email')).'|'.$request->ip().'|'.$request->getHost()
            );
        });
    }
}
