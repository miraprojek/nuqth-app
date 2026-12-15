<?php

namespace App\Accounting;

use App\Models\Anggaran;
use App\Models\BosRealisasi;

/**
 * Aturan Dana BOS (D-088): batas belanja honor = persen pagu sesuai status pondok (negeri/swasta, pengaturan
 * `bos.batas_honor_persen_*`, menyesuaikan juknis BOS terbaru).
 */
final class DanaBos
{
    /** @var array<string, string> */
    public const KOMPONEN = [
        'honor' => 'Pembayaran honor',
        'pembelajaran' => 'Kegiatan pembelajaran & ekstrakurikuler',
        'asesmen' => 'Asesmen/evaluasi pembelajaran',
        'administrasi' => 'Administrasi kegiatan sekolah',
        'perpustakaan' => 'Pengembangan perpustakaan',
        'daya_jasa' => 'Langganan daya & jasa',
        'pemeliharaan' => 'Pemeliharaan sarana & prasarana',
        'multimedia' => 'Penyediaan alat multimedia pembelajaran',
        'lainnya' => 'Lainnya sesuai juknis',
    ];

    public static function persenHonor(): int
    {
        $negeri = (string) pengaturan('pondok.status', 'swasta') === 'negeri';

        return (int) pengaturan($negeri ? 'bos.batas_honor_persen_negeri' : 'bos.batas_honor_persen_swasta', $negeri ? 20 : 40);
    }

    public static function batasHonor(Anggaran $rkas): int
    {
        return intdiv($rkas->pagu_pendapatan * self::persenHonor(), 100);
    }

    public static function realisasiHonor(Anggaran $rkas): int
    {
        return (int) BosRealisasi::query()->withoutGlobalScopes()->where('status', 'aktif')->where('komponen_bos', 'honor')
            ->whereIn('anggaran_baris_id', $rkas->baris()->select('id'))->sum('jumlah');
    }
}
