<?php

namespace App\Http\Controllers;

use App\Enums\StatusDokumenVerifikasi;
use App\Support\Verifikasi\VerifikasiDokumenService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Response;

/**
 * Halaman publik verifikasi QR dokumen akademik (Tahap 12D-1, D-164). Tanpa login, hanya baca, ter-throttle.
 * Hanya metadata daftar putih yang tampil: tidak ada nilai, NIK, alamat, nomor HP, atau tunggakan.
 */
final class VerifikasiDokumen extends Controller
{
    public function __invoke(string $kode, VerifikasiDokumenService $layanan): Response
    {
        $dok = $layanan->cari($kode);

        $status = match (true) {
            $dok === null => 'tidak_ditemukan',
            $dok->trashed(), $dok->status === StatusDokumenVerifikasi::Dicabut => 'dicabut',
            $dok->status === StatusDokumenVerifikasi::Diganti => 'diganti',
            default => 'valid',
        };

        $pengganti = $status === 'diganti' ? $dok?->penggantinya : null;

        /** @var View $view */
        $view = view('public.verifikasi-dokumen', [
            'status' => $status,
            'kode' => $dok->kode ?? mb_substr(trim($kode), 0, 60),
            'dok' => $dok,
            'pengganti' => $pengganti,
        ]);

        return response($view, $status === 'tidak_ditemukan' ? 404 : 200)
            ->header('X-Robots-Tag', 'noindex, nofollow')
            ->header('Cache-Control', 'no-store');
    }
}
