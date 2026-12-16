<?php

namespace App\Providers;

use App\Agent\Actor;
use App\Agent\ApprovalQueue;
use App\Agent\NullApprovalQueue;
use App\Checkers\PenandaKerja;
use App\Models\PerangkatAbsen;
use App\Models\TokenApi;
use App\Models\User;
use App\Policies\RolePolicy;
use App\Support\FeatureFlags;
use App\Support\PengalihSesi;
use App\Support\Settings;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Auth\Events\Login;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Laravel\Sanctum\Sanctum;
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
        // Memo hasil penanda kerja hanya sepanjang satu permintaan (badge sidebar dibaca berkali-kali).
        $this->app->scoped(PenandaKerja::class);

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

        // Perangkat absen: 120 permintaan/menit per perangkat (kiosk memindai terus-menerus).
        RateLimiter::for('perangkat', fn (Request $request): Limit => Limit::perMinute(120)->by(
            ($p = $request->attributes->get('perangkat')) instanceof PerangkatAbsen ? 'perangkat:'.$p->id : 'ip:'.$request->ip(),
        ));

        // REST API v1 (D-120): token Sanctum berskop, 120 permintaan/menit per token.
        Sanctum::usePersonalAccessTokenModel(TokenApi::class);
        RateLimiter::for('api-v1', fn (Request $request): Limit => Limit::perMinute((int) config('nuqth.api.batas_per_menit', 120))->by(
            ($a = $request->attributes->get('actor')) instanceof Actor && $a->apiTokenId !== null ? 'token:'.$a->apiTokenId : 'ip:'.$request->ip(),
        ));

        // Empty State seragam (SPEC §15A): ikon garis + satu kalimat bantu. Resource boleh menimpa.
        Table::configureUsing(fn (Table $table): Table => $table
            ->emptyStateIcon(Heroicon::OutlinedInbox)
            ->emptyStateDescription('Belum ada data. Data akan tampil di sini setelah ditambahkan atau diimpor.'));

        Event::listen(Login::class, function (Login $event): void {
            if ($event->user instanceof User && ! PengalihSesi::sedangAktif()) {
                // Telemetri login, bukan perubahan bisnis: tidak lewat Action/audit.
                $event->user->forceFill(['last_login_at' => now()])->saveQuietly();
            }
        });

        // Pemberitahuan ditandai dibaca/dihapus dari lonceng panel (bukan lewat Action) → lupakan penanda kerjanya.
        DatabaseNotification::updated(fn () => app(PenandaKerja::class)->lupakan('pemberitahuan'));
        DatabaseNotification::deleted(fn () => app(PenandaKerja::class)->lupakan('pemberitahuan'));
    }
}
