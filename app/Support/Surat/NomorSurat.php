<?php

namespace App\Support\Surat;

use App\Models\SuratKeluar;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Penomoran surat keluar `001/KODE/BULAN_ROMAWI/TAHUN` (D-097): urut per (kode, tahun), dikunci saat terbit agar
 * dua penerbitan serentak tidak mendapat nomor sama; unik (kode, tahun, urut) di DB sebagai jaring pengaman.
 */
final class NomorSurat
{
    private const ROMAWI = [1 => 'I', 'II', 'III', 'IV', 'V', 'VI', 'VII', 'VIII', 'IX', 'X', 'XI', 'XII'];

    public static function romawi(int $bulan): string
    {
        return self::ROMAWI[$bulan] ?? (string) $bulan;
    }

    /** @return array{nomor: string, urut: int, tahun: int} */
    public static function berikut(string $kode, Carbon $tanggal): array
    {
        $tahun = (int) $tanggal->format('Y');
        $terakhir = DB::table('surat_keluar')->where('kunci_penerbit', 'umum')->where('kode', $kode)->where('tahun', $tahun)->lockForUpdate()->max('urut');
        $urut = ((int) $terakhir) + 1;

        return ['nomor' => sprintf('%03d/%s/%s/%d', $urut, $kode, self::romawi((int) $tanggal->format('n')), $tahun), 'urut' => $urut, 'tahun' => $tahun];
    }

    public static function kodeVerifikasi(): string
    {
        do {
            $kode = Str::upper(Str::random(12));
        } while (preg_match('/^[A-Z0-9]{12}$/', $kode) !== 1 || SuratKeluar::query()->withoutGlobalScopes()->withTrashed()->where('kode_verifikasi', $kode)->exists());

        return $kode;
    }
}
