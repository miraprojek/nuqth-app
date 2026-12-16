<?php

namespace App\Mutu\Indikator;

use App\Filament\Pages\Pembinaan\JurnalKebiasaan;
use App\Mutu\HasilIndikator;
use App\Mutu\KonteksRapor;
use Illuminate\Support\Facades\DB;

/**
 * Karakter & kebiasaan 30 hari terakhir: rata-rata skor 7 Kebiasaan (0–7) → 0–100, dikurangi penalti pelanggaran
 * 2 poin per rata-rata poin pelanggaran per santri aktif (maksimal 20). Syarat: jurnal kebiasaan ≥ 7 hari.
 */
final class KarakterKebiasaan extends Indicator
{
    public const HARI = 30;

    public const MIN_HARI = 7;

    public const PENALTI_MAKS = 20;

    public function key(): string
    {
        return 'karakter';
    }

    public function label(): string
    {
        return 'Karakter & kebiasaan';
    }

    public function rumus(): string
    {
        return 'Rata-rata skor 7 Kebiasaan Anak Indonesia Hebat (0–7 → 0–100) dikurangi penalti pelanggaran (maks. 20).';
    }

    public function syaratMinimum(): string
    {
        return 'Jurnal 7 Kebiasaan terisi minimal 7 hari dalam 30 hari terakhir.';
    }

    public function menu(): string
    {
        return 'Jurnal 7 Kebiasaan';
    }

    public function tautan(): string
    {
        return JurnalKebiasaan::getUrl();
    }

    public function kumpulkan(KonteksRapor $konteks): array
    {
        $dari = $konteks->mulai(self::HARI);
        $q = DB::table('kebiasaan_harian')->whereBetween('tanggal', [$dari->toDateString(), $konteks->tanggal->toDateString()]);
        $konteks->batasiUnit($q, 'unit_id');
        $k = $q->selectRaw('count(*) as entri, avg(skor) as rata, count(distinct tanggal) as hari')->first();

        $p = DB::table('pelanggaran')->whereNull('deleted_at')->where('status', 'tercatat')
            ->whereBetween('waktu', [$dari->startOfDay(), $konteks->tanggal->endOfDay()]);
        $konteks->batasiUnit($p, 'unit_id');

        $s = DB::table('santri')->whereNull('deleted_at')->where('status', 'aktif');
        $konteks->batasiUnit($s, 'unit_id');

        return [
            'entri' => (int) ($k->entri ?? 0),
            'rata_kebiasaan' => round((float) ($k->rata ?? 0), 2),
            'hari' => (int) ($k->hari ?? 0),
            'poin' => (int) $p->sum('poin'),
            'santri_aktif' => $s->count(),
        ];
    }

    public function nilai(array $data): HasilIndikator
    {
        $hari = (int) self::angka($data, 'hari');
        $ada = self::angka($data, 'entri') > 0;
        $santri = self::angka($data, 'santri_aktif');
        $penalti = $santri > 0 ? min(self::PENALTI_MAKS, self::angka($data, 'poin') / $santri * 2) : 0.0;
        $skor = $ada ? self::angka($data, 'rata_kebiasaan') / 7 * 100 - $penalti : null;

        return $this->hasil(
            $skor,
            $ada && $hari >= self::MIN_HARI,
            $skor === null ? 'Belum ada jurnal 7 Kebiasaan.' : 'Rata-rata kebiasaan '.number_format(self::angka($data, 'rata_kebiasaan'), 1, ',', '.').'/7'
                .($penalti > 0 ? ', penalti pelanggaran '.number_format($penalti, 1, ',', '.') : '').'.',
            'Baru '.$hari.' hari jurnal kebiasaan (perlu ≥ '.self::MIN_HARI.' hari).',
            $data,
        );
    }
}
