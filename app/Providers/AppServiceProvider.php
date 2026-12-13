<?php

namespace App\Providers;

use App\Agent\ApprovalQueue;
use App\Agent\NullApprovalQueue;
use App\Support\FeatureFlags;
use App\Support\Settings;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(Settings::class);
        $this->app->singleton(FeatureFlags::class);

        // Fase 12 mengganti ini dengan antrean persetujuan agent yang nyata.
        $this->app->bind(ApprovalQueue::class, NullApprovalQueue::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Model::shouldBeStrict(! $this->app->isProduction());
    }
}
