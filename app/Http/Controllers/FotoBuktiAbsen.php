<?php

namespace App\Http\Controllers;

use App\Models\AbsensiWajah;
use App\Support\Wajah\FotoBukti;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Foto bukti absen di luar geofence, hanya lewat URL bertanda tangan berumur pendek (SPEC §14)
 * untuk pemegang izin lihat/putuskan absen lokasi pada unitnya.
 */
final class FotoBuktiAbsen extends Controller
{
    public function __invoke(int $absensiWajah): StreamedResponse
    {
        $user = auth()->user();
        abort_unless($user !== null && ($user->can('absensi_wajah.putuskan') || $user->can('absensi_wajah.view')), 403);

        // Global scope unit membatasi ke unit pengguna.
        $absen = AbsensiWajah::query()->findOrFail($absensiWajah);
        abort_if($absen->foto_bukti === null || ! Storage::disk(FotoBukti::DISK)->exists($absen->foto_bukti), 404);

        return Storage::disk(FotoBukti::DISK)->response($absen->foto_bukti, 'bukti-absen-'.$absen->id.'.jpg', [
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
