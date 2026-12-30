<?php

namespace App\Providers;

use App\Models\PersonalAccessToken;
use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Laravel\Sanctum\Sanctum;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Gate::define('admin', fn (User $user) => $user->is_admin);

        // Skips the last_used_at write on most requests (see the model).
        Sanctum::usePersonalAccessTokenModel(PersonalAccessToken::class);

        $this->configureRateLimiting();
    }

    /**
     * Each limit keeps its own counter, so (say) a busy chat never blocks a report.
     */
    private function configureRateLimiting(): void
    {
        $perUser = fn (string $name, int $perMinute) => RateLimiter::for(
            $name,
            fn (Request $request) => Limit::perMinute($perMinute)->by($request->user()?->id ?: $request->ip()),
        );

        $perUser('chat', 30);
        $perUser('advice', 30);
        $perUser('hint', 30);
        $perUser('reports', 10);
        $perUser('invitations', 10);
        $perUser('new-games', 20);
        $perUser('account-deletion', 6);

        RateLimiter::for('login', fn (Request $request) => Limit::perMinute(6)->by($request->ip()));
        RateLimiter::for('register', fn (Request $request) => Limit::perMinute(10)->by($request->ip()));
    }
}
