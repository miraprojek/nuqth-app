<?php

namespace App\Http\Controllers;

use App\Enums\StatusLayanan;
use App\Enums\StatusSkl;
use App\Models\Skl;
use App\Models\SuratKeluar;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Response;

/**
 * Halaman publik verifikasi QR SKL/E-Ijazah (SPEC §6.3) dan surat keluar bernomor (Fase 8, D-097). Hanya data minimum yang ditampilkan
 * (nama, NIS tersamar, unit, nomor, tanggal lulus) — tanpa tanggal lahir/NIK (UU PDP). Hanya baca.
 */
final class VerifikasiSkl extends Controller
{
    public function __invoke(string $kode): Response
    {
        $kode = strtoupper(trim($kode));
        $skl = preg_match('/^[A-Z0-9]{6,20}$/', $kode) === 1
            ? Skl::query()->withoutGlobalScopes()->with('unit')->where('kode_verifikasi', $kode)->first()
            : null;

        // Bukan SKL → mungkin surat keluar terbit (kode QR sama formatnya).
        $surat = $skl === null && preg_match('/^[A-Z0-9]{6,20}$/', $kode) === 1
            ? SuratKeluar::query()->withoutGlobalScopes()->where('jenis_surat', 'umum')->where('kode_verifikasi', $kode)->whereIn('status', [StatusLayanan::Terbit->value, StatusLayanan::Dibatalkan->value])->first()
            : null;

        $status = match (true) {
            $surat !== null => $surat->status === StatusLayanan::Dibatalkan || $surat->trashed() ? 'dicabut' : 'valid',
            $skl === null => 'tidak_ditemukan',
            $skl->status === StatusSkl::Dicabut || $skl->trashed() => 'dicabut',
            default => 'valid',
        };

        /** @var View $view */
        $view = view('public.verifikasi', [
            'status' => $status,
            'kode' => $kode,
            'skl' => $skl,
            'surat' => $surat,
            'nisSamar' => $skl === null ? null : self::samarkan((string) ($skl->data['santri']['nis'] ?? '')),
        ]);

        return response($view, $status === 'tidak_ditemukan' ? 404 : 200)
            ->header('X-Robots-Tag', 'noindex, nofollow')
            ->header('Cache-Control', 'no-store');
    }

    /** "202607012" → "20•••••12". */
    public static function samarkan(string $nis): string
    {
        $n = mb_strlen($nis);

        if ($n <= 4) {
            return str_repeat('•', $n);
        }

        return mb_substr($nis, 0, 2).str_repeat('•', $n - 4).mb_substr($nis, -2);
    }
}
