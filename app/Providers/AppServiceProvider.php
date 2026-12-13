<?php

namespace App\Providers;

use App\Agent\ApprovalQueue;
use App\Agent\NullApprovalQueue;
use App\Models\User;
use App\Policies\RolePolicy;
use App\Support\FeatureFlags;
use App\Support\PengalihSesi;
use App\Support\Settings;
use Illuminate\Auth\Events\Login;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Spatie\Permission\Models\Role;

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

        // Super Admin aktif memegang semua izin (SPEC §5.1).
        Gate::before(fn (mixed $user): ?bool => $user instanceof User && $user->isActive() && $user->isSuperAdmin() ? true : null);
        Gate::policy(Role::class, RolePolicy::class);

        // Kebijakan sandi minimal (SPEC §14). Di production ditambah huruf, angka, dan cek kebocoran.
        Password::defaults(fn (): Password => $this->app->isProduction()
            ? Password::min(8)->letters()->numbers()->uncompromised()
            : Password::min(8));

        Event::listen(Login::class, function (Login $event): void {
            if ($event->user instanceof User && ! PengalihSesi::sedangAktif()) {
                // Telemetri login, bukan perubahan bisnis: tidak lewat Action/audit.
                $event->user->forceFill(['last_login_at' => now()])->saveQuietly();
            }
        });
    }
}
