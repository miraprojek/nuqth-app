<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Support\Portal\KonteksPortal;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Gerbang Portal Santri & Wali: tamu → /portal/masuk; akun nonaktif → keluar; staf (tanpa izin portal)
 * → panel admin. Konteks portal (santri yang dilihat) dipasang ke container; `?anak=` divalidasi
 * terhadap hubungan santri–wali (403 bila bukan anaknya).
 */
final class AksesPortal
{
    private const RUTE_ALUMNI = ['portal', 'portal.berkas*', 'portal.ijazah*', 'portal.tracer*', 'portal.profil*', 'portal.pesan', 'portal.tiket', 'portal.rapor', 'portal.dokumen', 'portal.pemandu'];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User) {
            return redirect()->guest(route('filament.admin.auth.login'));
        }

        if (! $user->isActive()) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();

            return redirect()->route('filament.admin.auth.login')->with('galat_masuk', 'Akun tidak aktif. Hubungi admin pondok.');
        }

        if (! $user->can('portal.akses')) {
            return redirect('/admin');
        }

        $konteks = new KonteksPortal($user);
        app()->instance(KonteksPortal::class, $konteks);

        if ($request->filled('anak')) {
            abort_unless($konteks->pilih($request->integer('anak')), 403, 'Data ini bukan milik Anda.');
        }

        // Halaman santri aktif (jadwal, absensi, hafalan, AI Tutor, …) tidak berlaku untuk alumni.
        if ($konteks->isAlumni() && ! $request->routeIs(self::RUTE_ALUMNI)) {
            return redirect()->route('portal');
        }

        return $next($request);
    }
}
