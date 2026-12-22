<?php

namespace App\Support\Lisan;

use App\Agent\Actor;
use App\Models\Santri;
use App\Models\UjianLisanGiliran;
use App\Models\UjianLisanMajelis;
use App\Models\UjianLisanNilai;
use App\Models\UjianLisanPenguji;

/**
 * Nilai & akses penguji ujian lisan (Tahap 12C-2, D-157/D-158). Nilai giliran = rata-rata tiap aspek antar penguji,
 * lalu rata-rata aspek dibulatkan 1 desimal; nilai 0–100 = skala × 10. Koreksi ketua menggantikan hasil hitung.
 */
final class NilaiLisan
{
    /** Penugasan penguji milik aktor pada pos & tanggal majelis ini (pegawai atau santri senior). */
    public static function penguji(Actor $actor, UjianLisanMajelis $majelis): ?UjianLisanPenguji
    {
        $user = $actor->user();

        if ($user === null) {
            return null;
        }

        $pegawai = $user->pegawai?->id;
        $santri = Santri::query()->withoutGlobalScopes()->where('user_id', $user->id)->value('id');

        if ($pegawai === null && $santri === null) {
            return null;
        }

        return UjianLisanPenguji::query()->where('ujian_lisan_pos_id', $majelis->ujian_lisan_pos_id)->whereDate('tanggal', $majelis->tanggal)
            ->where(fn ($q) => $q->when($pegawai !== null, fn ($w) => $w->orWhere('pegawai_id', $pegawai))->when($santri !== null, fn ($w) => $w->orWhere('santri_id', $santri)))
            ->first();
    }

    /** Hitung ulang nilai giliran dari semua nilai penguji. */
    public static function hitung(UjianLisanGiliran $g): void
    {
        $perAspek = UjianLisanNilai::query()->where('ujian_lisan_giliran_id', $g->id)->get()->groupBy('aspek_kode')
            ->map(fn ($n): float => (float) $n->avg(fn (UjianLisanNilai $x): float => (float) $x->nilai));
        $skala = $perAspek->isEmpty() ? null : round($perAspek->avg(), 1);
        $akhir = $g->koreksi_ketua !== null ? (float) $g->koreksi_ketua : $skala;

        $g->forceFill(['nilai_skala' => $skala, 'nilai' => $akhir === null ? null : round($akhir * 10, 2)])->save();
    }

    /** @param  list<array{min: float|int, nama: string, nama_arab?: string|null}>  $predikat */
    public static function predikat(?float $skala, array $predikat): ?string
    {
        if ($skala === null) {
            return null;
        }

        usort($predikat, fn (array $a, array $b): int => (float) $b['min'] <=> (float) $a['min']);

        foreach ($predikat as $p) {
            if ($skala >= (float) $p['min']) {
                return $p['nama'];
            }
        }

        return null;
    }
}
