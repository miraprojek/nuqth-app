<?php

namespace App\Http\Controllers;

use App\Support\Masker;
use App\Support\Ujian\QrPeserta;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Response;

/**
 * Halaman publik verifikasi QR kartu peserta ujian (Tahap 12C-1, D-145). Hanya data minimum: event, nomor peserta, dan
 * nama tersamar. Alasan penangguhan, NIS, kelas, dan ruang tidak pernah tampil. Hanya baca.
 */
final class VerifikasiUjian extends Controller
{
    public function __invoke(string $token): Response
    {
        $p = QrPeserta::cari($token);

        if ($p?->event->trashed()) {
            $p = null;
        }

        $status = match (true) {
            $p === null => 'tidak_ditemukan',
            ! $p->status_kelayakan->bolehIkut() => 'hubungi',
            ! $p->event->status->kartuBerlaku() => 'berakhir',
            default => 'valid',
        };

        /** @var View $view */
        $view = view('public.verifikasi-ujian', ['status' => $status, 'peserta' => $p, 'nama' => $p === null ? null : Masker::nama($p->santri->nama)]);

        return response($view, $p === null ? 404 : 200)
            ->header('X-Robots-Tag', 'noindex, nofollow')
            ->header('Cache-Control', 'no-store')
            ->header('Referrer-Policy', 'no-referrer');
    }
}
