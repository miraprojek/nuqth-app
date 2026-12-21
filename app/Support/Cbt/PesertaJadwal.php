<?php

namespace App\Support\Cbt;

use App\Actions\Akademik\Ujian\TerbitkanUjian;
use App\Enums\StatusPeserta;
use App\Enums\StatusSantri;
use App\Models\Kelas;
use App\Models\Santri;
use App\Models\Ujian;
use App\Models\UjianEventPeserta;
use App\Models\UjianPeserta;

/**
 * Peserta jadwal CBT = anggota rombel peserta (dua rombel, D-135). Diselaraskan saat jadwal diaktifkan atau disegarkan;
 * peserta yang sudah mulai mengerjakan tidak pernah dikeluarkan atau dipindah sesi. Dipanggil Action, bukan UI.
 */
final class PesertaJadwal
{
    /** @return array{total: int, baru: int, dikeluarkan: int, tanpa_kartu: int} */
    public static function selaraskan(Ujian $ujian): array
    {
        $kartu = $ujian->ujian_event_id === null ? collect() : UjianEventPeserta::query()->where('ujian_event_id', $ujian->ujian_event_id)->get()->keyBy('santri_id');
        $ada = UjianPeserta::query()->where('ujian_id', $ujian->id)->get()->keyBy('santri_id');
        [$anggota, $baru] = [[], 0];

        foreach (Kelas::query()->withoutGlobalScopes()->whereIn('id', $ujian->kelas()->pluck('kelas_id'))->orderBy('nama')->get() as $kelas) {
            $ids = Santri::query()->withoutGlobalScopes()->whereNull('deleted_at')->anggotaRombel($kelas->id)->where('status', StatusSantri::Aktif->value)->orderBy('nama')->orderBy('id')->pluck('id');

            foreach ($ids as $id) {
                $id = (int) $id;

                if (isset($anggota[$id])) {
                    continue;
                }

                $anggota[$id] = true;
                /** @var UjianEventPeserta|null $k */
                $k = $kartu->get($id);
                $p = $ada->get($id) ?? new UjianPeserta(['ujian_id' => $ujian->id, 'santri_id' => $id, 'kode_akses' => TerbitkanUjian::acak(6), 'status' => StatusPeserta::Belum, 'sesi_ke' => 0]);
                $baru += $p->exists ? 0 : 1;

                if (! $p->exists || $p->status === StatusPeserta::Belum) {
                    $p->fill(['kelas_id' => $kelas->id, 'ruang_id' => $k !== null ? $k->ruang_id : $kelas->ruang_id, 'ujian_event_peserta_id' => $k?->id])->save();
                }
            }
        }

        $keluar = UjianPeserta::query()->where('ujian_id', $ujian->id)->where('status', StatusPeserta::Belum->value)->whereNull('mulai_pada')
            ->whereNotIn('santri_id', array_keys($anggota))->delete();
        self::bagi($ujian);

        return [
            'total' => UjianPeserta::query()->where('ujian_id', $ujian->id)->count(),
            'baru' => $baru,
            'dikeluarkan' => (int) $keluar,
            'tanpa_kartu' => $ujian->ujian_event_id === null ? 0 : count(array_diff_key($anggota, $kartu->all())),
        ];
    }

    /**
     * Bagi rata per ruang ke tiap sesi. Bawaan hanya peserta yang belum punya sesi sah; $ulang = semua yang belum mulai.
     *
     * @return int jumlah peserta yang mendapat sesi
     */
    public static function bagi(Ujian $ujian, bool $ulang = false): int
    {
        $n = count(JendelaSesi::untuk($ujian));
        $semua = UjianPeserta::query()->where('ujian_id', $ujian->id)->with(['kelas', 'santri'])->get()
            ->sortBy(fn (UjianPeserta $p): string => "{$p->kelas->nama}|{$p->santri->nama}|{$p->id}");
        $bebas = $semua->filter(fn (UjianPeserta $p): bool => $p->status === StatusPeserta::Belum && ($ulang || $p->sesi_ke < 1 || $p->sesi_ke > $n));
        $isi = [];

        foreach ($semua->diff($bebas) as $p) {
            $isi[$p->ruang_id ?? 0][$p->sesi_ke] = ($isi[$p->ruang_id ?? 0][$p->sesi_ke] ?? 0) + 1;
        }

        foreach ($bebas as $p) {
            $ruang = $p->ruang_id ?? 0;
            $sesi = 1;

            for ($s = 2; $s <= $n; $s++) {
                $sesi = ($isi[$ruang][$s] ?? 0) < ($isi[$ruang][$sesi] ?? 0) ? $s : $sesi;
            }

            $isi[$ruang][$sesi] = ($isi[$ruang][$sesi] ?? 0) + 1;
            $p->update(['sesi_ke' => $sesi]);
        }

        return $bebas->count();
    }
}
