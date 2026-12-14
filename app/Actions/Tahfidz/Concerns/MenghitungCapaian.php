<?php

namespace App\Actions\Tahfidz\Concerns;

use App\Enums\JenisSetoran;
use App\Models\SetoranHafalan;
use App\Models\TahfidzCapaian;
use App\Support\Tahfidz\HitungTahfidz;

/**
 * Menyusun ulang ringkasan capaian 30 juz satu santri dari setoran ziyadah yang lulus (D-064).
 * Dipanggil di dalam transaksi Action setoran/pembatalan.
 */
trait MenghitungCapaian
{
    protected function hitungUlangCapaian(int $santriId): TahfidzCapaian
    {
        $setoran = SetoranHafalan::query()->withoutGlobalScopes(['unit', 'kelas'])
            ->where('santri_id', $santriId)
            ->where('jenis', JenisSetoran::Ziyadah->value)
            ->where('lulus', true)
            ->get(['indeks_awal', 'indeks_akhir', 'tanggal']);

        $hasil = HitungTahfidz::capaian($setoran->map(fn (SetoranHafalan $s): array => [$s->indeks_awal, $s->indeks_akhir]));

        /** @var TahfidzCapaian */
        return TahfidzCapaian::query()->updateOrCreate(['santri_id' => $santriId], [
            'ayat_hafal' => $hasil['ayat_hafal'],
            'juz_penuh' => $hasil['juz_penuh'],
            'per_juz' => $hasil['per_juz'],
            'setoran_terakhir' => $setoran->max('tanggal'),
        ]);
    }
}
