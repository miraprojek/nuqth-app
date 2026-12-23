<?php

namespace App\Support\Potensi;

use App\Enums\StatusDokumenVerifikasi;
use App\Enums\StatusProfilPotensi;
use App\Models\DokumenVerifikasi;
use App\Models\PotensiHasil;
use App\Models\PotensiPersetujuan;
use App\Models\PotensiProfil;
use App\Support\Kepribadian\PenarikanLaporan;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Satu-satunya gerbang persetujuan wali (§B2 butir 4, D-194). EQ, SQ, IQ, dan penalaran butuh persetujuan aktif; KM/VAK tidak.
 * Hasil tanpa persetujuan aktif disembunyikan, tidak dihapus, dan muncul lagi bila wali menyetujui kembali.
 */
final class PersetujuanPotensi
{
    public const CAKUPAN = ['EQ' => 'Kecerdasan emosional (EQ)', 'SQ' => 'Kecerdasan spiritual (SQ)', 'IQ' => 'Hasil tes IQ dari psikolog', 'PENALARAN' => 'Tes penalaran (bukan IQ)'];

    /** Awalan `alasan_cabut` QR; hanya kode yang dicabut karena sebab ini yang terbit lagi saat wali menyetujui kembali. */
    public const ALASAN_QR = 'Persetujuan wali dicabut';

    /** jenis => [kunci ringkasan profil, kolom sumber profil] */
    private const PROFIL = ['EQ' => ['eq', 'hasil_eq_id'], 'SQ' => ['sq', 'hasil_sq_id'], 'IQ' => ['iq', 'iq_eksternal_id'], 'PENALARAN' => ['penalaran', 'hasil_penalaran_id']];

    public static function perlu(string $jenis): bool
    {
        return isset(self::CAKUPAN[$jenis]);
    }

    public static function berlaku(int $santriId): ?PotensiPersetujuan
    {
        return PotensiPersetujuan::query()->withoutGlobalScope('unit')->berlaku()->where('santri_id', $santriId)->latest('id')->first();
    }

    public static function aktif(int $santriId, string $jenis): bool
    {
        return ! self::perlu($jenis) || in_array($jenis, self::berlaku($santriId)->cakupan ?? [], true);
    }

    /** @throws ValidationException */
    public static function pastikan(int $santriId, string $jenis, string $kunci = 'santri_id'): void
    {
        if (! self::aktif($santriId, $jenis)) {
            throw ValidationException::withMessages([$kunci => 'Belum ada persetujuan '.istilah('wali').' yang berlaku untuk '.self::CAKUPAN[$jenis].'.']);
        }
    }

    /**
     * Batasi ke baris yang persetujuannya masih berlaku.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $q
     * @param  string|null  $jenis  null = baca dari kolom `jenis_analisis`
     * @return Builder<TModel>
     */
    public static function saring(Builder $q, ?string $jenis = null): Builder
    {
        $tabel = $q->getModel()->getTable();
        $izin = fn () => DB::table('potensi_persetujuan as pp')->selectRaw('1')->whereColumn('pp.santri_id', "{$tabel}.santri_id")
            ->where('pp.disetujui', true)->whereNull('pp.dicabut_at')->whereNull('pp.deleted_at');

        if ($jenis !== null) {
            return $q->whereExists($izin()->whereJsonContains('pp.cakupan', $jenis));
        }

        return $q->where(fn (Builder $w) => $w->whereNotIn("{$tabel}.jenis_analisis", array_keys(self::CAKUPAN))
            ->orWhereExists($izin()->whereRaw("JSON_CONTAINS(pp.cakupan, JSON_QUOTE({$tabel}.jenis_analisis))")));
    }

    /**
     * Tarik akibat pencabutan: QR laporan dicabut, dan profil yang memuat jenis itu kembali DRAF tanpa bagian tersebut.
     * Laporan Kepribadian terbit yang memuatnya juga kembali draf (D-204).
     *
     * @param  list<string>  $jenis
     */
    public static function tarik(int $santriId, array $jenis, ?int $userId, string $alasan = self::ALASAN_QR): void
    {
        $qr = PotensiHasil::query()->withoutGlobalScope('unit')->where('santri_id', $santriId)->whereIn('jenis_analisis', $jenis)->whereNotNull('dokumen_verifikasi_id')->pluck('dokumen_verifikasi_id')->all();

        foreach (PotensiProfil::query()->withoutGlobalScope('unit')->where('santri_id', $santriId)->get() as $p) {
            $kena = array_values(array_filter($jenis, fn (string $j): bool => isset(self::PROFIL[$j]) && $p->getAttribute(self::PROFIL[$j][1]) !== null));

            if ($kena === []) {
                continue;
            }

            if ($p->dokumen_verifikasi_id !== null) {
                $qr[] = $p->dokumen_verifikasi_id;
            }

            $kunci = array_map(fn (string $j): string => self::PROFIL[$j][0], $kena);
            // Rekomendasi dan aturan silang bisa berasal dari jenis yang dicabut, jadi ikut dibuang sampai profil disusun ulang.
            $buang = array_flip([...$kunci, 'rekomendasi', 'silang']);
            $p->update([
                ...array_fill_keys(array_map(fn (string $j): string => self::PROFIL[$j][1], $kena), null),
                'ringkasan' => array_diff_key($p->ringkasan, $buang), 'narasi_terpadu' => array_diff_key($p->narasi_terpadu, $buang),
                'status' => StatusProfilPotensi::Draf, 'disetujui_oleh' => null, 'disetujui_at' => null, 'dokumen_verifikasi_id' => null,
            ]);
        }

        self::cabutQr($qr, $userId, $alasan);
        PenarikanLaporan::tarik(PenarikanLaporan::memuat($santriId, $jenis), $userId, $alasan);
    }

    /** @param  array<int, int>  $ids */
    public static function cabutQr(array $ids, ?int $userId, string $alasan): void
    {
        DokumenVerifikasi::query()->withoutGlobalScopes()->whereIn('id', $ids)->where('status', StatusDokumenVerifikasi::Sah->value)
            ->update(['status' => StatusDokumenVerifikasi::Dicabut->value, 'dicabut_at' => now(), 'dicabut_oleh' => $userId, 'alasan_cabut' => $alasan]);
    }
}
