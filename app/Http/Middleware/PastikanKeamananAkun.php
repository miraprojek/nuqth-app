<?php

namespace App\Http\Middleware;

use App\Filament\Pages\Auth\Profil;
use App\Models\User;
use App\Support\PengalihSesi;
use Closure;
use Filament\Notifications\Notification;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Akun yang sandinya direset admin wajib mengganti sandi sebelum memakai panel (SPEC §14).
 * Verifikasi dua langkah wajib ditangani MFA bawaan Filament (AdminPanelProvider).
 */
class PastikanKeamananAkun
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (
            $user instanceof User
            && $user->wajib_ganti_sandi
            && ! PengalihSesi::sedangAktif()
            && ! $request->routeIs('filament.admin.auth.profile', 'filament.admin.auth.logout', 'filament.admin.auth.multi-factor-authentication.*')
            && ! $request->is('livewire*')
        ) {
            Notification::make()
                ->title('Ganti kata sandi Anda')
                ->body('Kata sandi Anda dibuat atau direset oleh admin. Buat sandi baru sebelum melanjutkan.')
                ->warning()
                ->persistent()
                ->send();

            return redirect(Profil::getUrl(panel: 'admin'));
        }

        return $next($request);
    }
}
