<?php

namespace App\Queries\Keuangan;

use App\Enums\StatusTagihan;
use App\Models\Santri;
use App\Models\Tagihan;
use App\Models\TagihanCicilan;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Carbon;

/**
 * Umur piutang santri dari subledger tagihan (SPEC §6.11). Tagihan bercicilan diumurkan per cicilan:
 * pembayaran & potongan dianggap melunasi cicilan paling awal lebih dulu.
 */
final class UmurPiutang
{
    public const KELOMPOK = [
        'belum' => 'Belum jatuh tempo',
        '1_30' => '1–30 hari',
        '31_60' => '31–60 hari',
        '61_90' => '61–90 hari',
        'lebih_90' => '> 90 hari',
    ];

    /**
     * @return array{kelompok: array<string, int>, total: int, jumlah_tagihan: int, santri: list<array{santri_id: int, nama: string, unit: string, total: int, terlama: int}>}
     */
    public static function hitung(?string $perTanggal = null, ?int $unitId = null, ?string $dana = null): array
    {
        $hari = Carbon::parse($perTanggal ?? Carbon::today()->toDateString())->startOfDay();
        $kelompok = array_fill_keys(array_keys(self::KELOMPOK), 0);
        $perSantri = [];
        $jumlah = 0;

        // Baris mentah, bukan model: ribuan tagihan terbuka dibaca sekaligus (D-246).
        $tagihan = Tagihan::query()->withoutGlobalScopes(['unit'])
            ->whereIn('status', [StatusTagihan::Belum, StatusTagihan::Sebagian])
            ->where('tanggal', '<=', $hari->toDateString())
            ->when($unitId !== null, fn ($q) => $q->where('unit_id', $unitId))
            ->when($dana !== null, fn ($q) => $q->where('dana', $dana))
            ->toBase()->get(['id', 'santri_id', 'jumlah', 'diskon', 'terbayar', 'jatuh_tempo']);
        $nama = Santri::query()->withoutGlobalScopes(['unit', 'kelas'])->toBase()
            ->leftJoin('units', fn (JoinClause $j) => $j->on('units.id', '=', 'santri.unit_id')->whereNull('units.deleted_at'))
            ->whereIn('santri.id', $tagihan->pluck('santri_id')->unique()->values())
            ->get(['santri.id', 'santri.nama', 'units.nama as unit'])->keyBy('id');
        $telatPer = [];

        $cicilan = TagihanCicilan::query()->whereIn('tagihan_id', $tagihan->pluck('id'))->orderBy('ke')->toBase()->get(['tagihan_id', 'jumlah', 'jatuh_tempo'])->groupBy('tagihan_id');

        foreach ($tagihan as $t) {
            $sisa = (int) $t->jumlah - (int) $t->diskon - (int) $t->terbayar;

            if ($sisa <= 0) {
                continue;
            }

            $jumlah++;
            $bagian = [];
            $jadwal = $cicilan->get($t->id);

            if ($jadwal !== null && $jadwal->isNotEmpty()) {
                $lunas = $t->diskon + $t->terbayar;

                foreach ($jadwal as $c) {
                    $tutup = min($lunas, $c->jumlah);
                    $lunas -= $tutup;

                    if ($c->jumlah - $tutup > 0) {
                        $bagian[] = [$c->jumlah - $tutup, $c->jatuh_tempo];
                    }
                }
            } else {
                $bagian[] = [$sisa, $t->jatuh_tempo];
            }

            foreach ($bagian as [$nilai, $tempo]) {
                $telat = $telatPer[$tempo] ??= max(0, (int) Carbon::parse($tempo)->diffInDays($hari));
                $kelompok[self::kelompok($telat)] += $nilai;

                $s = $perSantri[$t->santri_id] ?? ['santri_id' => $t->santri_id, 'nama' => (string) ($nama[$t->santri_id]->nama ?? '-'), 'unit' => $nama[$t->santri_id]->unit ?? '-', 'total' => 0, 'terlama' => 0];
                $s['total'] += $nilai;
                $s['terlama'] = max($s['terlama'], $telat);
                $perSantri[$t->santri_id] = $s;
            }
        }

        usort($perSantri, fn (array $a, array $b): int => [$b['terlama'], $b['total']] <=> [$a['terlama'], $a['total']]);

        return ['kelompok' => $kelompok, 'total' => array_sum($kelompok), 'jumlah_tagihan' => $jumlah, 'santri' => $perSantri];
    }

    public static function kelompok(int $hariTelat): string
    {
        return match (true) {
            $hariTelat <= 0 => 'belum',
            $hariTelat <= 30 => '1_30',
            $hariTelat <= 60 => '31_60',
            $hariTelat <= 90 => '61_90',
            default => 'lebih_90',
        };
    }
}
