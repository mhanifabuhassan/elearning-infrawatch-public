<?php

namespace App\Providers;

use App\Models\User;
use App\Monitoring\MetricsProvider;
use App\Monitoring\MockMetricsProvider;
use App\Monitoring\PrometheusMetricsProvider;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(MetricsProvider::class, function () {
            return match (config('monitoring.mode')) {
                'mock' => new MockMetricsProvider,
                'prometheus' => app(PrometheusMetricsProvider::class),
                default => abort(503, 'Metrics provider unavailable'),
            };
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Gate::define('admin', fn (User $user) => (bool) $user->is_admin);
    }
}
