<?php

namespace App\Support\Surat;

use App\Enums\JenisSurat;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Nomor surat resmi, urut per penerbit, jenis, dan tahun (D-225). Panggil di dalam transaksi pengesahan: baris penghitungnya dikunci sampai selesai. */
final class PenomoranSurat
{
    /** Batas kolom nomor di dokumen verifikasi. */
    private const MAKS = 80;

    /**
     * @param  array{kunci: string, kode: string, pola: string, kode_jenis: array<string, string>}  $profil
     * @return array{nomor: string, kode: string, urut: int, tahun: int}
     */
    public static function berikut(array $profil, JenisSurat $jenis, Carbon $tanggal): array
    {
        $kunci = ['kunci_penerbit' => $profil['kunci'], 'jenis' => $jenis->value, 'tahun' => $tanggal->year];
        DB::table('surat_counter')->insertOrIgnore([...$kunci, 'terakhir' => 0]);
        $urut = (int) DB::table('surat_counter')->where($kunci)->lockForUpdate()->value('terakhir') + 1;
        DB::table('surat_counter')->where($kunci)->update(['terakhir' => $urut]);
        $nomor = self::format($profil, $jenis, $tanggal, $urut);

        if (mb_strlen($nomor) > self::MAKS) {
            throw ValidationException::withMessages(['pola_nomor' => 'Nomor surat lebih dari '.self::MAKS.' karakter. Persingkat polanya di Kop & Nomor Surat.']);
        }

        return ['nomor' => $nomor, 'kode' => $profil['kode_jenis'][$jenis->value], 'urut' => $urut, 'tahun' => $tanggal->year];
    }

    /** @param  array{kode: string, pola: string, kode_jenis: array<string, string>}  $profil */
    public static function format(array $profil, JenisSurat $jenis, Carbon $tanggal, int $urut): string
    {
        $pola = (string) preg_replace_callback('/\{urut(?::([1-6]))?\}/', fn (array $m): string => str_pad((string) $urut, (int) ($m[1] ?? 1), '0', STR_PAD_LEFT), $profil['pola']);

        return strtr($pola, ['{kode_jenis}' => $profil['kode_jenis'][$jenis->value], '{kode_lembaga}' => $profil['kode'], '{bulan_romawi}' => NomorSurat::romawi($tanggal->month),
            '{bulan}' => $tanggal->format('m'), '{tahun}' => (string) $tanggal->year]);
    }

    /** Alasan pola ditolak; null bila sah. Urut, kode jenis, kode lembaga, dan tahun wajib ada supaya nomor antarpenerbit tidak pernah sama. */
    public static function galatPola(string $pola): ?string
    {
        foreach (['/\{urut(:[1-6])?\}/' => '{urut:3}', '/\{kode_jenis\}/' => '{kode_jenis}', '/\{kode_lembaga\}/' => '{kode_lembaga}', '/\{tahun\}/' => '{tahun}'] as $wajib => $nama) {
            if (preg_match_all($wajib, $pola) !== 1) {
                return "Pola nomor wajib memuat {$nama} tepat satu kali.";
            }
        }

        $sisa = (string) preg_replace('/\{(urut(:[1-6])?|kode_jenis|kode_lembaga|bulan_romawi|bulan|tahun)\}/', '', $pola);

        return preg_match('#^[A-Za-z0-9/.\-]*$#', $sisa) === 1 ? null : 'Pola nomor memuat penanda atau karakter yang tidak dikenal.';
    }
}
